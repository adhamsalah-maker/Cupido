<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels pour le système de notifications.
 * Couvre l'affichage, le marquage comme lu et la suppression (soft-delete).
 */
final class NotificationControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        $this->em = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();

        // Met à jour le schéma
        $schemaTool->updateSchema($metadata);

        // Nettoyage des données
        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable $e) {
                try {
                    $connection->executeStatement("DELETE FROM \"$table\"");
                } catch (\Throwable $innerE) {}
            }
        }
    }



    private function createNotification(Utilisateur $user, string $type, string $content, bool $read = false): Notification
    {
        $n = new Notification($user, $type, $content);
        $n->setLu($read);
        $this->em->persist($n);
        $this->em->flush();
        return $n;
    }

    /**
     * Récupère le token CSRF depuis la page des notifications.
     * Nécessaire car le token est stocké en session et généré côté serveur.
     */
    private function csrfFromNotificationsPage(string $actionPath): string
    {
        $crawler = $this->client->request('GET', '/notifications');
        $this->assertResponseIsSuccessful();

        $selector = sprintf('form[action="%s"] input[name="_token"]', $actionPath);
        $node = $crawler->filter($selector);

        if ($node->count() === 0) {
            $selectorAbs = sprintf('form[action$="%s"] input[name="_token"]', $actionPath);
            $node = $crawler->filter($selectorAbs);
        }

        if ($node->count() === 0) {
            $this->fail(sprintf('Token CSRF introuvable pour action="%s"', $actionPath));
        }

        $token = (string) $node->attr('value');
        $this->assertNotSame('', $token);

        return $token;
    }

    /**
     * Vérifie que la page des notifications n'est pas accessible sans connexion.
     */
    public function testNotificationsRequireAuthentication(): void
    {
        $this->client->request('GET', '/notifications');
        $this->assertResponseRedirects('/signin');
    }

    /**
     * Vérifie que chaque utilisateur ne voit que ses propres notifications
     * et que le compteur de non-lues est correct.
     */
    public function testListShowsOnlyCurrentUserNotificationsAndUnreadCount(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'u1@example.com', 'prenom' => 'U1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u2 = $this->createTestUser($this->em, ['email' => 'u2@example.com', 'prenom' => 'U2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->createNotification($u1, 'MESSAGE', 'Bonjour', false);
        $this->createNotification($u1, 'MATCH', 'Vous avez un match', true);
        $this->createNotification($u2, 'MESSAGE', 'Notif U2', false);

        $this->client->loginUser($u1);

        $this->client->request('GET', '/notifications');
        $this->assertResponseIsSuccessful();

        // U1 voit ses notifs
        $this->assertSelectorTextContains('body', 'Bonjour');
        $this->assertSelectorTextContains('body', 'Vous avez un match');

        // Mais pas celles de U2
        $this->assertSelectorTextNotContains('body', 'Notif U2');

        // 1 seule non lue
        $this->assertSelectorTextContains('body', 'Non lues : 1');
    }

    /**
     * Vérifie que marquer une notification comme lue nécessite un token CSRF valide
     * et que seul le propriétaire peut modifier sa notification.
     */
    public function testMarkReadRequiresOwnershipAndValidCsrf(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'u1@example.com', 'prenom' => 'U1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u1Id = $u1->getId();
        $u2 = $this->createTestUser($this->em, ['email' => 'u2@example.com', 'prenom' => 'U2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $n1 = $this->createNotification($u1, 'MESSAGE', 'A lire', false);
        $n1Id = $n1->getId();
        $n2 = $this->createNotification($u2, 'MESSAGE', 'Notif U2', false);
        $n2Id = $n2->getId();

        $this->client->loginUser($u1);

        // Token CSRF bidon => refusé
        $this->client->request('POST', '/notifications/' . $n1Id . '/read', ['_token' => 'bad']);
        $this->assertResponseStatusCodeSame(403);

        // Token valide + proprio => ça passe
        $readPath = '/notifications/' . $n1Id . '/read';
        $token = $this->csrfFromNotificationsPage($readPath);

        $this->client->request('POST', $readPath, ['_token' => $token]);
        $this->assertResponseRedirects('/notifications');

        // Essayer de marquer la notif d'un autre => refusé
        $otherReadPath = '/notifications/' . $n2Id . '/read';
        $this->client->request('POST', $otherReadPath, ['_token' => 'any_token']);
        $this->assertResponseStatusCodeSame(403);

        // On vérifie que n1 est bien passée en "lue"
        $this->em->clear();
        $n1Reloaded = $this->em->getRepository(Notification::class)->find($n1Id);
        $this->assertNotNull($n1Reloaded);
        $this->assertTrue($n1Reloaded->isLu());
    }

    /**
     * Vérifie que supprimer une notification applique un soft-delete (deletedAt non null).
     * La notif disparaît de l'affichage mais reste en base.
     */
    public function testDeleteIsSoftDeleteAndRequiresOwnershipAndCsrf(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'u1@example.com', 'prenom' => 'U1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u1Id = $u1->getId();
        $u2 = $this->createTestUser($this->em, ['email' => 'u2@example.com', 'prenom' => 'U2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $n1 = $this->createNotification($u1, 'MESSAGE', 'A supprimer', false);
        $n1Id = $n1->getId();
        $n2 = $this->createNotification($u2, 'MESSAGE', 'Notif U2', false);
        $n2Id = $n2->getId();

        $this->client->loginUser($u1);

        // Token bidon => refusé
        $this->client->request('POST', '/notifications/' . $n1Id . '/delete', ['_token' => 'bad']);
        $this->assertResponseStatusCodeSame(403);

        // Token valide => suppression OK
        $deletePath = '/notifications/' . $n1Id . '/delete';
        $deleteToken = $this->csrfFromNotificationsPage($deletePath);

        $this->client->request('POST', $deletePath, ['_token' => $deleteToken]);
        $this->assertResponseRedirects('/notifications');

        // La notif ne s'affiche plus
        $this->client->followRedirect();
        $this->assertSelectorTextNotContains('body', 'A supprimer');

        // Essayer de supprimer la notif d'un autre => refusé
        $otherDeletePath = '/notifications/' . $n2Id . '/delete';
        $this->client->request('POST', $otherDeletePath, ['_token' => 'any_token']);
        $this->assertResponseStatusCodeSame(403);

        // En base, n1 a bien un deletedAt
        $this->em->clear();
        $n1Reloaded = $this->em->getRepository(Notification::class)->find($n1Id);
        $this->assertNotNull($n1Reloaded);
        $this->assertNotNull($n1Reloaded->getDeletedAt());
    }

    /**
     * Vérifie qu'accéder à une notification inexistante retourne une 404.
     */
    public function testNotFoundNotificationReturns404(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'u1@example.com', 'prenom' => 'U1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $this->client->loginUser($u1);

        // ID inexistant => 404
        $this->client->request('POST', '/notifications/99999/read', ['_token' => 'any']);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/notifications/99999/delete', ['_token' => 'any']);
        $this->assertResponseStatusCodeSame(404);
    }
}
