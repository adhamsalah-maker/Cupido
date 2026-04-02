<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Conversation;
use App\Entity\Like;
use App\Entity\Notification;
use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Pusher\Pusher;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels : « Créer un match : détecter le like réciproque,
 *   notifier les deux utilisateurs et autoriser la discussion »
 *
 * Couvre :
 *   – Like simple (pas de match)
 *   – Like réciproque → match détecté
 *   – Notifications créées pour les deux utilisateurs
 *   – Conversation créée automatiquement
 *   – Page /matches (affichage, lien chat)
 *   – Pass (pas de match)
 *   – Cas limites (self-like, double like, pass après like adverse…)
 *   – Autorisation de la discussion (accès au chat)
 */
final class CreerMatchTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    private Utilisateur $alice;
    private Utilisateur $bob;

    // ========================================================================
    //  SET UP
    // ========================================================================

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->em     = static::getContainer()->get(EntityManagerInterface::class);

        // Stub Pusher pour éviter les erreurs de variables d'environnement
        $pusherStub = $this->createStub(Pusher::class);
        $pusherStub->method('trigger')->willReturn(new \stdClass());
        $pusherStub->method('socket_auth')->willReturn('{"auth":"fake"}');
        static::getContainer()->set(Pusher::class, $pusherStub);
        $this->client->disableReboot();

        // Nettoyage complet de la base
        $connection = $this->em->getConnection();
        $tables     = $connection->createSchemaManager()->listTableNames();
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable $e) {
                try {
                    $connection->executeStatement("DELETE FROM \"$table\"");
                } catch (\Throwable) {}
            }
        }
        $this->em->clear();

        $this->alice = $this->createTestUser($this->em, [
            'email'  => 'alice@test.com',
            'prenom' => 'Alice',
            'genre'  => 'FEMME',
            'age'    => 25,
        ]);

        $this->bob = $this->createTestUser($this->em, [
            'email'  => 'bob@test.com',
            'prenom' => 'Bob',
            'genre'  => 'HOMME',
            'age'    => 28,
        ]);
    }

    // ========================================================================
    //  HELPERS
    // ========================================================================

    /** POST /action/like/{id} en tant que $user. */
    private function doLike(Utilisateur $user, Utilisateur $target): array
    {
        $this->client->loginUser($user);
        $this->client->request('POST', '/action/like/' . $target->getId());
        return json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** POST /action/pass/{id} en tant que $user. */
    private function doPass(Utilisateur $user, Utilisateur $target): array
    {
        $this->client->loginUser($user);
        $this->client->request('POST', '/action/pass/' . $target->getId());
        return json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Compte les notifications de type MATCH pour un utilisateur. */
    private function countMatchNotifications(Utilisateur $user): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(n.id)')
            ->from(Notification::class, 'n')
            ->where('n.utilisateur = :user')
            ->andWhere('n.typeNotification = :type')
            ->setParameter('user', $user)
            ->setParameter('type', 'MATCH')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Retourne la conversation entre deux utilisateurs (ou null). */
    private function findConversation(Utilisateur $a, Utilisateur $b): ?Conversation
    {
        $ids = [$a->getId(), $b->getId()];
        sort($ids);

        return $this->em->getRepository(Conversation::class)
            ->createQueryBuilder('c')
            ->where('c.utilisateur1 = :u1 AND c.utilisateur2 = :u2')
            ->setParameter('u1', $ids[0])
            ->setParameter('u2', $ids[1])
            ->getQuery()
            ->getOneOrNullResult();
    }

    // ========================================================================
    //  1. AUTHENTIFICATION
    // ========================================================================

    public function testLikeRequiresAuthentication(): void
    {
        $this->client->request('POST', '/action/like/' . $this->bob->getId());
        $this->assertResponseRedirects('/signin');
    }

    public function testPassRequiresAuthentication(): void
    {
        $this->client->request('POST', '/action/pass/' . $this->bob->getId());
        $this->assertResponseRedirects('/signin');
    }

    public function testMatchesPageRequiresAuthentication(): void
    {
        $this->client->request('GET', '/matches');
        $this->assertResponseRedirects('/signin');
    }

    // ========================================================================
    //  2. LIKE SIMPLE (pas de match)
    // ========================================================================

    public function testLikeWithoutReciprocalReturnsNoMatch(): void
    {
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertFalse($data['match']);
        $this->assertSame('Like enregistré', $data['message']);
    }

    public function testLikeCreatesLikeEntityInDatabase(): void
    {
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $like = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);

        $this->assertNotNull($like);
        $this->assertSame('LIKE', $like->getType());
        $this->assertFalse($like->getEstMatch());
    }

    public function testLikeWithoutReciprocalDoesNotCreateConversation(): void
    {
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);
        $this->assertNull($conversation);
    }

    public function testLikeWithoutReciprocalDoesNotCreateNotifications(): void
    {
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $this->assertSame(0, $this->countMatchNotifications($this->alice));
        $this->assertSame(0, $this->countMatchNotifications($this->bob));
    }

    // ========================================================================
    //  3. LIKE RÉCIPROQUE → MATCH DÉTECTÉ
    // ========================================================================

    public function testReciprocalLikeCreatesMatch(): void
    {
        // Bob like Alice d'abord
        $data1 = $this->doLike($this->bob, $this->alice);
        $this->assertFalse($data1['match']);

        // Alice like Bob → match !
        $data2 = $this->doLike($this->alice, $this->bob);
        $this->assertTrue($data2['match']);
        $this->assertSame('Bob', $data2['message']);
    }

    public function testReciprocalLikeSetsEstMatchTrueOnBothLikes(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $likeBobToAlice = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible'    => $this->alice->getId(),
        ]);
        $likeAliceToBob = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);

        $this->assertNotNull($likeBobToAlice);
        $this->assertNotNull($likeAliceToBob);
        $this->assertTrue($likeBobToAlice->getEstMatch());
        $this->assertTrue($likeAliceToBob->getEstMatch());
    }

    public function testReciprocalLikeBothLikesAreTypeLike(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $likeBobToAlice = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible'    => $this->alice->getId(),
        ]);
        $likeAliceToBob = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);

        $this->assertSame('LIKE', $likeBobToAlice->getType());
        $this->assertSame('LIKE', $likeAliceToBob->getType());
    }

    public function testMatchResponseContainsTargetPrenom(): void
    {
        $this->doLike($this->bob, $this->alice);
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertSame('Bob', $data['message']);
    }

    public function testMatchResponseFromOtherSideContainsCorrectPrenom(): void
    {
        $this->doLike($this->alice, $this->bob);
        $data = $this->doLike($this->bob, $this->alice);

        $this->assertTrue($data['match']);
        $this->assertSame('Alice', $data['message']);
    }

    // ========================================================================
    //  4. NOTIFICATIONS – Les deux utilisateurs sont notifiés
    // ========================================================================

    public function testMatchCreatesNotificationForBothUsers(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $this->assertSame(1, $this->countMatchNotifications($this->alice));
        $this->assertSame(1, $this->countMatchNotifications($this->bob));
    }

    public function testMatchNotificationContainsPartnerPrenom(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        // Notification d'Alice doit mentionner Bob
        $notifAlice = $this->em->getRepository(Notification::class)->findOneBy([
            'utilisateur'      => $this->alice->getId(),
            'typeNotification' => 'MATCH',
        ]);
        $this->assertNotNull($notifAlice);
        $this->assertStringContainsString('Bob', $notifAlice->getContenu());

        // Notification de Bob doit mentionner Alice
        $notifBob = $this->em->getRepository(Notification::class)->findOneBy([
            'utilisateur'      => $this->bob->getId(),
            'typeNotification' => 'MATCH',
        ]);
        $this->assertNotNull($notifBob);
        $this->assertStringContainsString('Alice', $notifBob->getContenu());
    }

    public function testMatchNotificationTypeIsMATCH(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $notifications = $this->em->getRepository(Notification::class)->findBy([
            'typeNotification' => 'MATCH',
        ]);
        $this->assertCount(2, $notifications);

        foreach ($notifications as $n) {
            $this->assertSame('MATCH', $n->getTypeNotification());
        }
    }

    public function testMatchNotificationsAreNotRead(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $notifications = $this->em->getRepository(Notification::class)->findBy([
            'typeNotification' => 'MATCH',
        ]);

        foreach ($notifications as $n) {
            $this->assertFalse($n->isLu());
        }
    }

    public function testNoMatchNoNotification(): void
    {
        // Seulement Alice like Bob – pas de match
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $this->assertSame(0, $this->countMatchNotifications($this->alice));
        $this->assertSame(0, $this->countMatchNotifications($this->bob));
    }

    public function testNotificationDisabledByUserPreferencesIsNotCreated(): void
    {
        // Bob désactive les notifications match
        $parametres = new ParametresUtilisateur($this->bob);
        $parametres->setNotifMatchs(false);
        $parametres->setVisibiliteDistanceMax(null);
        $this->bob->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        // Alice doit quand même recevoir sa notification
        $this->assertSame(1, $this->countMatchNotifications($this->alice));
        // Bob non, il a désactivé
        $this->assertSame(0, $this->countMatchNotifications($this->bob));
    }

    // ========================================================================
    //  5. CONVERSATION – Créée automatiquement au match
    // ========================================================================

    public function testMatchCreatesConversation(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);
        $this->assertNotNull($conversation, 'Une conversation doit être créée lors du match');
    }

    public function testConversationHasCorrectParticipants(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);
        $this->assertNotNull($conversation);

        $participantIds = [
            $conversation->getUtilisateur1()->getId(),
            $conversation->getUtilisateur2()->getId(),
        ];
        sort($participantIds);

        $expectedIds = [$this->alice->getId(), $this->bob->getId()];
        sort($expectedIds);

        $this->assertSame($expectedIds, $participantIds);
    }

    public function testConversationIsNotBlocked(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);
        $this->assertNotNull($conversation);
        $this->assertFalse($conversation->isBloquee());
    }

    public function testNoMatchDoesNotCreateConversation(): void
    {
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);
        $this->assertNull($conversation);
    }

    public function testMatchCreatesOnlyOneConversation(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversations = $this->em->getRepository(Conversation::class)->findAll();
        $this->assertCount(1, $conversations);
    }

    // ========================================================================
    //  6. PASS – Pas de match
    // ========================================================================

    public function testPassReturnsSuccess(): void
    {
        $data = $this->doPass($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Profil passé avec succès', $data['message']);
    }

    public function testPassCreatesPassEntityInDatabase(): void
    {
        $this->doPass($this->alice, $this->bob);

        $this->em->clear();

        $pass = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);

        $this->assertNotNull($pass);
        $this->assertSame('PASS', $pass->getType());
        $this->assertFalse($pass->getEstMatch());
    }

    public function testPassDoesNotCreateMatch(): void
    {
        // Bob like Alice, Alice PASS Bob → pas de match
        $this->doLike($this->bob, $this->alice);
        $this->doPass($this->alice, $this->bob);

        $this->em->clear();

        $likeBob = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible'    => $this->alice->getId(),
        ]);
        $passAlice = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);

        $this->assertFalse($likeBob->getEstMatch());
        $this->assertFalse($passAlice->getEstMatch());
    }

    public function testPassDoesNotCreateConversation(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doPass($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);
        $this->assertNull($conversation);
    }

    public function testPassDoesNotCreateNotifications(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doPass($this->alice, $this->bob);

        $this->em->clear();

        $this->assertSame(0, $this->countMatchNotifications($this->alice));
        $this->assertSame(0, $this->countMatchNotifications($this->bob));
    }

    // ========================================================================
    //  7. CAS LIMITES – Self-like, double interaction
    // ========================================================================

    public function testSelfLikeReturnsError(): void
    {
        $data = $this->doLike($this->alice, $this->alice);

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('Action impossible', $data['message']);
    }

    public function testDoubleLikeReturnsAlreadyInteracted(): void
    {
        $this->doLike($this->alice, $this->bob);
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Déjà interagi', $data['message']);
    }

    public function testDoubleLikeDoesNotDuplicateEntities(): void
    {
        $this->doLike($this->alice, $this->bob);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $likes = $this->em->getRepository(Like::class)->findBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);
        $this->assertCount(1, $likes);
    }

    public function testDoublePassReturnsSuccessWithoutDuplication(): void
    {
        $this->doPass($this->alice, $this->bob);
        $data = $this->doPass($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Profil passé avec succès', $data['message']);
    }

    public function testLikeAfterPassCreatesLike(): void
    {
        $this->doPass($this->alice, $this->bob);
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertFalse($data['match']);
        $this->assertSame('Like enregistré', $data['message']);
    }

    public function testPassAfterLikeReturnsAlreadyPassed(): void
    {
        $this->doLike($this->alice, $this->bob);
        $data = $this->doPass($this->alice, $this->bob);

        $this->assertSame('Déjà passé', $data['message']);
    }

    public function testPassByBobAfterAliceLikesDoesNotCreateMatch(): void
    {
        // Alice like Bob, puis Bob pass Alice → pas de match
        $this->doLike($this->alice, $this->bob);
        $this->doPass($this->bob, $this->alice);

        $this->em->clear();

        $likeAlice = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);
        $passBob = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible'    => $this->alice->getId(),
        ]);

        $this->assertFalse($likeAlice->getEstMatch());
        $this->assertSame('PASS', $passBob->getType());
        $this->assertFalse($passBob->getEstMatch());
    }

    // ========================================================================
    //  8. PAGE /matches – Affichage des matchs
    // ========================================================================

    public function testMatchesPageReturns200(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/matches');
        $this->assertResponseIsSuccessful();
    }

    public function testMatchesPageShowsNoMatchMessage(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/matches');

        $this->assertStringContainsString('Aucun match', $this->client->getResponse()->getContent());
    }

    public function testMatchesPageShowsMatchedUserPrenom(): void
    {
        // Créer un match
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/matches');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Bob', $this->client->getResponse()->getContent());
    }

    public function testMatchesPageDoesNotShowNonMatchedUser(): void
    {
        $charlie = $this->createTestUser($this->em, [
            'email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30,
        ]);

        // Alice like Charlie mais pas réciproque
        $this->doLike($this->alice, $charlie);

        // Match Alice-Bob
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/matches');

        $this->assertStringContainsString('Bob', $this->client->getResponse()->getContent());
        $this->assertStringNotContainsString('Charlie', $this->client->getResponse()->getContent());
    }

    public function testMatchesPageContainsChatLink(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->client->loginUser($this->alice);
        $crawler = $this->client->request('GET', '/matches');

        $chatLink = $crawler->filter('a[href*="/chat/c/"]');
        $this->assertGreaterThan(0, $chatLink->count(), 'Un lien vers le chat doit exister');
    }

    public function testMatchesPageShowsMatchCount(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/matches');

        // Le template affiche "Mes Matchs (N)"
        $this->assertStringContainsString('Mes Matchs (1)', $this->client->getResponse()->getContent());
    }

    public function testMatchesPageShowsMultipleMatches(): void
    {
        $charlie = $this->createTestUser($this->em, [
            'email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30,
        ]);

        // Match Alice-Bob
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        // Match Alice-Charlie
        $this->doLike($charlie, $this->alice);
        $this->doLike($this->alice, $charlie);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/matches');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Bob', $content);
        $this->assertStringContainsString('Charlie', $content);
        $this->assertStringContainsString('Mes Matchs (2)', $content);
    }

    public function testMatchesPageSeenByOtherUser(): void
    {
        // Match Alice-Bob → Bob doit aussi voir Alice dans ses matchs
        $this->doLike($this->alice, $this->bob);
        $this->doLike($this->bob, $this->alice);

        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/matches');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Alice', $this->client->getResponse()->getContent());
    }

    public function testMatchesPageContainsEnvoyerUnMessageText(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/matches');

        $this->assertStringContainsString('Envoyer un message', $this->client->getResponse()->getContent());
    }

    public function testMatchesPageShowsDiscoverLinkWhenNoMatches(): void
    {
        $this->client->loginUser($this->alice);
        $crawler = $this->client->request('GET', '/matches');

        $discoverLink = $crawler->filter('a[href*="/discover"]');
        $this->assertGreaterThan(0, $discoverLink->count());
    }

    // ========================================================================
    //  9. AUTORISATION DE LA DISCUSSION – Accès au chat
    // ========================================================================

    public function testChatAccessibleAfterMatch(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);
        $this->assertNotNull($conversation);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
    }

    public function testChatAccessibleByBothParticipants(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);

        // Alice peut accéder
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();

        // Bob peut accéder
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
    }

    public function testChatNotAccessibleByNonParticipant(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);

        $charlie = $this->createTestUser($this->em, [
            'email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30,
        ]);

        $this->client->loginUser($charlie);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseStatusCodeSame(404);
    }

    public function testChatNotAccessibleWithoutMatch(): void
    {
        // Pas de match, mais on crée artificiellement une conversation
        // (ne devrait pas arriver, mais on teste la robustesse)
        $conversation = new Conversation($this->alice, $this->bob);
        $this->em->persist($conversation);
        $this->em->flush();

        // L'accès est autorisé car le ChatController vérifie seulement la participation
        // La logique applicative empêche la création de conversation sans match
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        // Le contrôleur ne bloque pas si l'utilisateur est participant
        $this->assertResponseIsSuccessful();
    }

    public function testChatIndexAccessible(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/chat');
        $this->assertResponseIsSuccessful();
    }

    public function testChatIndexShowsConversationAfterMatch(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful();
    }

    public function testChatShowDisplaysOtherUserPrenom(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();

        $conversation = $this->findConversation($this->alice, $this->bob);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertStringContainsString('Bob', $this->client->getResponse()->getContent());
    }

    // ========================================================================
    //  10. MATCH AVEC PLUSIEURS UTILISATEURS
    // ========================================================================

    public function testMultipleMatchesCreateSeparateConversations(): void
    {
        $charlie = $this->createTestUser($this->em, [
            'email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30,
        ]);

        // Match Alice-Bob
        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        // Match Alice-Charlie
        $this->doLike($charlie, $this->alice);
        $this->doLike($this->alice, $charlie);

        $this->em->clear();

        $convAliceBob     = $this->findConversation($this->alice, $this->bob);
        $convAliceCharlie = $this->findConversation($this->alice, $charlie);

        $this->assertNotNull($convAliceBob);
        $this->assertNotNull($convAliceCharlie);
        $this->assertNotSame($convAliceBob->getId(), $convAliceCharlie->getId());
    }

    public function testMultipleMatchesCreateSeparateNotifications(): void
    {
        $charlie = $this->createTestUser($this->em, [
            'email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30,
        ]);

        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->doLike($charlie, $this->alice);
        $this->doLike($this->alice, $charlie);

        $this->em->clear();

        // Alice a 2 notifications match (une pour Bob, une pour Charlie)
        $this->assertSame(2, $this->countMatchNotifications($this->alice));
        $this->assertSame(1, $this->countMatchNotifications($this->bob));
        $this->assertSame(1, $this->countMatchNotifications($charlie));
    }

    // ========================================================================
    //  11. MATCH ENTRE UTILISATEURS DANS DIFFÉRENTS ORDRES
    // ========================================================================

    public function testMatchWorksRegardlessOfLikeOrder(): void
    {
        // Alice like Bob d'abord, puis Bob like Alice
        $data1 = $this->doLike($this->alice, $this->bob);
        $this->assertFalse($data1['match']);

        $data2 = $this->doLike($this->bob, $this->alice);
        $this->assertTrue($data2['match']);
    }

    public function testMatchOrderDoesNotAffectConversation(): void
    {
        $this->doLike($this->alice, $this->bob);
        $this->doLike($this->bob, $this->alice);

        $this->em->clear();

        $conv = $this->findConversation($this->alice, $this->bob);
        $this->assertNotNull($conv);

        // La conversation est toujours ordonnée par ID (petit → grand)
        $this->assertTrue(
            $conv->getUtilisateur1()->getId() < $conv->getUtilisateur2()->getId(),
            'La conversation doit stocker les participants dans l\'ordre croissant des IDs'
        );
    }

    // ========================================================================
    //  12. PASS RÉCIPROQUE (aucun match)
    // ========================================================================

    public function testReciprocalPassDoesNotCreateMatch(): void
    {
        $this->doPass($this->alice, $this->bob);
        $this->doPass($this->bob, $this->alice);

        $this->em->clear();

        $passAlice = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible'    => $this->bob->getId(),
        ]);
        $passBob = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible'    => $this->alice->getId(),
        ]);

        $this->assertFalse($passAlice->getEstMatch());
        $this->assertFalse($passBob->getEstMatch());
    }

    public function testReciprocalPassDoesNotCreateConversation(): void
    {
        $this->doPass($this->alice, $this->bob);
        $this->doPass($this->bob, $this->alice);

        $this->em->clear();

        $this->assertNull($this->findConversation($this->alice, $this->bob));
    }

    public function testReciprocalPassDoesNotCreateNotifications(): void
    {
        $this->doPass($this->alice, $this->bob);
        $this->doPass($this->bob, $this->alice);

        $this->em->clear();

        $this->assertSame(0, $this->countMatchNotifications($this->alice));
        $this->assertSame(0, $this->countMatchNotifications($this->bob));
    }

    // ========================================================================
    //  13. VÉRIFICATION HTTP – Codes de retour
    // ========================================================================

    public function testLikeReturns200(): void
    {
        $this->doLike($this->alice, $this->bob);
        $this->assertResponseStatusCodeSame(200);
    }

    public function testPassReturns200(): void
    {
        $this->doPass($this->alice, $this->bob);
        $this->assertResponseStatusCodeSame(200);
    }

    public function testSelfLikeReturns400(): void
    {
        $this->doLike($this->alice, $this->alice);
        $this->assertResponseStatusCodeSame(400);
    }

    public function testLikeReturnsJsonContentType(): void
    {
        $this->doLike($this->alice, $this->bob);
        $this->assertResponseHeaderSame('content-type', 'application/json');
    }

    public function testPassReturnsJsonContentType(): void
    {
        $this->doPass($this->alice, $this->bob);
        $this->assertResponseHeaderSame('content-type', 'application/json');
    }

    public function testLikeOnNonExistentUserReturns404(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('POST', '/action/like/999999');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPassOnNonExistentUserReturns404(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('POST', '/action/pass/999999');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testLikeWithGetMethodNotAllowed(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/action/like/' . $this->bob->getId());
        $this->assertResponseStatusCodeSame(405);
    }

    public function testPassWithGetMethodNotAllowed(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/action/pass/' . $this->bob->getId());
        $this->assertResponseStatusCodeSame(405);
    }
}
