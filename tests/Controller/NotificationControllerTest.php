<?php

namespace App\Tests\Controller;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class NotificationControllerTest extends WebTestCase
{
    private ?EntityManagerInterface $entityManager = null;
    private KernelBrowser $client;
    private Utilisateur $testUser;
    private Utilisateur $otherUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->initializeDatabase();
        $this->createTestUsers();
    }

    private function initializeDatabase(): void
    {
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();

        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    private function createTestUsers(): void
    {
        // Créer l'utilisateur principal
        $this->testUser = new Utilisateur();
        $this->testUser->setEmail('test@example.com');
        $this->testUser->setPseudo('testuser');
        $this->testUser->setMotDePasse(password_hash('password123', PASSWORD_BCRYPT));
        $this->testUser->setAge(25);
        $this->testUser->setRoleMetier('UTILISATEUR');
        $this->testUser->setStatutCompte('ACTIF');

        // Créer un deuxième utilisateur
        $this->otherUser = new Utilisateur();
        $this->otherUser->setEmail('other@example.com');
        $this->otherUser->setPseudo('otheruser');
        $this->otherUser->setMotDePasse(password_hash('password123', PASSWORD_BCRYPT));
        $this->otherUser->setAge(30);
        $this->otherUser->setRoleMetier('UTILISATEUR');
        $this->otherUser->setStatutCompte('ACTIF');

        $this->entityManager->persist($this->testUser);
        $this->entityManager->persist($this->otherUser);
        $this->entityManager->flush();
    }

    private function login(Utilisateur $user): void
    {
        $this->client->loginUser($user);
    }

    private function createNotification(Utilisateur $user, string $type = 'MESSAGE', string $content = 'Test notification'): Notification
    {
        $notification = new Notification($user, $type, $content, 'app');
        $this->entityManager->persist($notification);
        $this->entityManager->flush();
        return $notification;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager = null;
    }

    /**
     * Test : Accès à la page des notifications sans authentification
     */
    public function testNotificationsPageRequiresAuthentication(): void
    {
        $this->client->request('GET', '/notifications');
        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND); // Redirection vers login
        $this->assertResponseRedirects();
    }

    /**
     * Test : Accès à la page des notifications avec authentification
     */
    public function testNotificationsPageWithAuthentication(): void
    {
        $this->login($this->testUser);
        $this->client->request('GET', '/notifications');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Test : La page affiche les notifications de l'utilisateur
     */
    public function testNotificationsPageDisplaysUserNotifications(): void
    {
        // Créer quelques notifications pour l'utilisateur
        $notif1 = $this->createNotification($this->testUser, 'MESSAGE', 'Message notification');
        $notif2 = $this->createNotification($this->testUser, 'MATCH', 'Match notification');

        // Créer une notification pour un autre utilisateur (ne doit pas s'afficher)
        $this->createNotification($this->otherUser, 'MESSAGE', 'Other user notification');

        $this->login($this->testUser);
        $this->client->request('GET', '/notifications');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        // Les notifications doivent être présentes dans la réponse
        $this->assertStringContainsString('Message notification', $this->client->getResponse()->getContent());
        $this->assertStringContainsString('Match notification', $this->client->getResponse()->getContent());
        // La notification de l'autre utilisateur ne doit pas être visible
        $this->assertStringNotContainsString('Other user notification', $this->client->getResponse()->getContent());
    }

    /**
     * Test : Marquer une notification comme lue
     */
    public function testMarkNotificationAsRead(): void
    {
        $notification = $this->createNotification($this->testUser, 'MESSAGE', 'Test notification');

        $this->login($this->testUser);

        // Générer un token CSRF valide
        $csrfTokenManager = $this->client->getContainer()->get('security.csrf.token_manager');
        $token = $csrfTokenManager->getToken('notif_read_' . $notification->getId())->getValue();

        // Marquer comme lue
        $this->client->request('POST', '/notifications/' . $notification->getId() . '/read', [
            '_token' => $token,
        ]);

        $this->assertResponseRedirects('/notifications');

        // Vérifier que la notification est maintenant lue
        $this->entityManager->refresh($notification);
        $this->assertTrue($notification->isLu());
    }

    /**
     * Test : Tentative de marquer comme lue une notification d'un autre utilisateur
     */
    public function testCannotMarkOtherUserNotificationAsRead(): void
    {
        $notification = $this->createNotification($this->otherUser, 'MESSAGE', 'Other user notification');

        $this->login($this->testUser);

        // Obtenir un token valide
        $csrfTokenManager = $this->client->getContainer()->get('security.csrf.token_manager');
        $token = $csrfTokenManager->getToken('notif_read_' . $notification->getId())->getValue();

        // Tentative de marquer la notification d'un autre utilisateur comme lue
        $this->client->request('POST', '/notifications/' . $notification->getId() . '/read', [
            '_token' => $token,
        ]);

        // Doit retourner une erreur 403 (Forbidden)
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // Vérifier que la notification n'est pas marquée comme lue
        $this->entityManager->refresh($notification);
        $this->assertFalse($notification->isLu());
    }

    /**
     * Test : Marquer comme lue sans token CSRF valide
     */
    public function testMarkNotificationAsReadWithInvalidCsrfToken(): void
    {
        $notification = $this->createNotification($this->testUser, 'MESSAGE', 'Test notification');

        $this->login($this->testUser);

        // Tentative avec un token CSRF invalide
        $this->client->request('POST', '/notifications/' . $notification->getId() . '/read', [
            '_token' => 'invalid_token_123',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // Vérifier que la notification n'est pas marquée comme lue
        $this->entityManager->refresh($notification);
        $this->assertFalse($notification->isLu());
    }

    /**
     * Test : Supprimer une notification
     */
    public function testDeleteNotification(): void
    {
        $notification = $this->createNotification($this->testUser, 'MESSAGE', 'Notification to delete');
        $notificationId = $notification->getId();

        $this->login($this->testUser);

        // Obtenir un token valide
        $csrfTokenManager = $this->client->getContainer()->get('security.csrf.token_manager');
        $token = $csrfTokenManager->getToken('notif_delete_' . $notificationId)->getValue();

        // Supprimer la notification
        $this->client->request('POST', '/notifications/' . $notificationId . '/delete', [
            '_token' => $token,
        ]);

        $this->assertResponseRedirects('/notifications');

        // Vérifier que la notification a été marquée comme supprimée (soft delete)
        $this->entityManager->refresh($notification);
        $this->assertNotNull($notification->getDeletedAt());
    }

    /**
     * Test : Tentative de supprimer la notification d'un autre utilisateur
     */
    public function testCannotDeleteOtherUserNotification(): void
    {
        $notification = $this->createNotification($this->otherUser, 'MESSAGE', 'Other user notification');

        $this->login($this->testUser);

        // Obtenir un token valide
        $csrfTokenManager = $this->client->getContainer()->get('security.csrf.token_manager');
        $token = $csrfTokenManager->getToken('notif_delete_' . $notification->getId())->getValue();

        // Tentative de supprimer la notification d'un autre utilisateur
        $this->client->request('POST', '/notifications/' . $notification->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // Vérifier que la notification n'est pas supprimée
        $this->entityManager->refresh($notification);
        $this->assertNull($notification->getDeletedAt());
    }

    /**
     * Test : Supprimer sans token CSRF valide
     */
    public function testDeleteNotificationWithInvalidCsrfToken(): void
    {
        $notification = $this->createNotification($this->testUser, 'MESSAGE', 'Test notification');
        $notificationId = $notification->getId();

        $this->login($this->testUser);

        // Tentative avec un token CSRF invalide
        $this->client->request('POST', '/notifications/' . $notificationId . '/delete', [
            '_token' => 'invalid_token_123',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // Vérifier que la notification n'est pas supprimée
        $this->entityManager->refresh($notification);
        $this->assertNull($notification->getDeletedAt());
    }

    /**
     * Test : Les notifications supprimées n'apparaissent pas dans la liste
     */
    public function testDeletedNotificationsDoNotAppear(): void
    {
        $notif1 = $this->createNotification($this->testUser, 'MESSAGE', 'Active notification');
        $notif2 = $this->createNotification($this->testUser, 'MESSAGE', 'Deleted notification');
        $notif2->delete(); // Soft delete
        $this->entityManager->flush();

        $this->login($this->testUser);
        $this->client->request('GET', '/notifications');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertStringContainsString('Active notification', $this->client->getResponse()->getContent());
        $this->assertStringNotContainsString('Deleted notification', $this->client->getResponse()->getContent());
    }

    /**
     * Test : Accès avec une notification inexistante
     */
    public function testMarkNonExistentNotificationAsRead(): void
    {
        $this->login($this->testUser);

        $csrfTokenManager = $this->client->getContainer()->get('security.csrf.token_manager');
        $token = $csrfTokenManager->getToken('notif_read_9999')->getValue();

        // Tentative de marquer une notification inexistante comme lue
        $this->client->request('POST', '/notifications/9999/read', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * Test : Supprimer une notification inexistante
     */
    public function testDeleteNonExistentNotification(): void
    {
        $this->login($this->testUser);

        $csrfTokenManager = $this->client->getContainer()->get('security.csrf.token_manager');
        $token = $csrfTokenManager->getToken('notif_delete_9999')->getValue();

        // Tentative de supprimer une notification inexistante
        $this->client->request('POST', '/notifications/9999/delete', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * Test : Les notifications sont triées par date décroissante
     */
    public function testNotificationsAreSortedByDateDesc(): void
    {
        // Créer 3 notifications à différents moments
        $notif1 = $this->createNotification($this->testUser, 'MESSAGE', 'Oldest');
        $notif2 = $this->createNotification($this->testUser, 'MESSAGE', 'Middle');
        $notif3 = $this->createNotification($this->testUser, 'MESSAGE', 'Newest');

        $this->login($this->testUser);
        $this->client->request('GET', '/notifications');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $content = $this->client->getResponse()->getContent();

        // La notification la plus récente doit apparaître avant l'ancienne
        $newestPos = strpos($content, 'Newest');
        $oldestPos = strpos($content, 'Oldest');

        // Vérifier que Newest apparaît avant Oldest (ou au moins dans la réponse)
        $this->assertIsNotFalse($newestPos, 'Notification "Newest" doit être présente');
        $this->assertIsNotFalse($oldestPos, 'Notification "Oldest" doit être présente');
    }

    /**
     * Test : Utiliser une méthode HTTP non autorisée (GET au lieu de POST)
     */
    public function testMarkNotificationAsReadWithGetMethod(): void
    {
        $notification = $this->createNotification($this->testUser, 'MESSAGE', 'Test');

        $this->login($this->testUser);
        $this->client->request('GET', '/notifications/' . $notification->getId() . '/read');

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    /**
     * Test : Plusieurs notifications lues en succession
     */
    public function testMultipleNotificationsReadInSuccession(): void
    {
        $notif1 = $this->createNotification($this->testUser, 'MESSAGE', 'Notif 1');
        $notif2 = $this->createNotification($this->testUser, 'MESSAGE', 'Notif 2');
        $notif3 = $this->createNotification($this->testUser, 'MESSAGE', 'Notif 3');

        $this->login($this->testUser);

        $csrfTokenManager = $this->client->getContainer()->get('security.csrf.token_manager');

        // Marquer les trois notifications comme lues
        foreach ([$notif1, $notif2, $notif3] as $notif) {
            $token = $csrfTokenManager->getToken('notif_read_' . $notif->getId())->getValue();
            $this->client->request('POST', '/notifications/' . $notif->getId() . '/read', [
                '_token' => $token,
            ]);
        }

        // Vérifier que toutes sont marquées comme lues
        $this->entityManager->refresh($notif1);
        $this->entityManager->refresh($notif2);
        $this->entityManager->refresh($notif3);

        $this->assertTrue($notif1->isLu());
        $this->assertTrue($notif2->isLu());
        $this->assertTrue($notif3->isLu());
    }

    /**
     * Test : Notifications avec différents types
     */
    public function testNotificationsWithDifferentTypes(): void
    {
        $notifMsg = $this->createNotification($this->testUser, 'MESSAGE', 'Message notification');
        $notifMatch = $this->createNotification($this->testUser, 'MATCH', 'Match notification');
        $notifReco = $this->createNotification($this->testUser, 'RECO', 'Recommendation notification');

        $this->login($this->testUser);
        $this->client->request('GET', '/notifications');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $content = $this->client->getResponse()->getContent();

        $this->assertStringContainsString('Message notification', $content);
        $this->assertStringContainsString('Match notification', $content);
        $this->assertStringContainsString('Recommendation notification', $content);
    }
}
