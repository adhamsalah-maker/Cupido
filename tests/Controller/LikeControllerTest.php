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
use Doctrine\ORM\Tools\SchemaTool;
use Pusher\Pusher;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LikeControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Pusher $pusherStub;
    private array $capturedPusherEvents = [];

    private Utilisateur $alice;
    private Utilisateur $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->capturedPusherEvents = [];
        $this->pusherStub = $this->createStub(Pusher::class);
        $this->pusherStub->method('socket_auth')->willReturn('{"auth":"fake"}');
        $this->pusherStub->method('trigger')->willReturnCallback(function (string $channel, string $event, array $payload) {
            $this->capturedPusherEvents[] = [$channel, $event, $payload];
            return new \stdClass();
        });
        static::getContainer()->set(Pusher::class, $this->pusherStub);
        $this->client->disableReboot();

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->updateSchema($metadata);

        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable) {
                try {
                    $connection->executeStatement("DELETE FROM \"$table\"");
                } catch (\Throwable) {
                }
            }
        }

        $this->alice = $this->createTestUser($this->em, [
            'email' => 'alice-like@test.com',
            'prenom' => 'Alice',
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
        $this->bob = $this->createTestUser($this->em, [
            'email' => 'bob-like@test.com',
            'prenom' => 'Bob',
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
    }

    private function doLike(Utilisateur $user, Utilisateur $target): array
    {
        $this->client->loginUser($user);
        $this->client->request('POST', '/action/like/' . $target->getId());

        return json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function doPass(Utilisateur $user, Utilisateur $target): array
    {
        $this->client->loginUser($user);
        $this->client->request('POST', '/action/pass/' . $target->getId());

        return json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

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

    public function testLikeUnknownProfileReturns404(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('POST', '/action/like/999999');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testLikeWithGetMethodReturns405(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/action/like/' . $this->bob->getId());

        $this->assertResponseStatusCodeSame(405);
    }

    public function testSelfLikeReturns400(): void
    {
        $data = $this->doLike($this->alice, $this->alice);

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('Action impossible', $data['message']);
    }

    public function testSimpleLikeReturnsMatchFalseAndPersistsLike(): void
    {
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertFalse($data['match']);
        $this->assertSame('Like enregistré', $data['message']);

        $this->em->clear();
        $like = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);

        $this->assertNotNull($like);
        $this->assertSame('LIKE', $like->getType());
        $this->assertFalse($like->getEstMatch());
        $this->assertNull($this->findConversation($this->alice, $this->bob));
        $this->assertSame(0, $this->countMatchNotifications($this->alice));
        $this->assertSame(0, $this->countMatchNotifications($this->bob));
        $this->assertCount(0, $this->capturedPusherEvents);
    }

    public function testDuplicateLikeReturnsAlreadyInteractedWithoutDuplication(): void
    {
        $this->doLike($this->alice, $this->bob);
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Déjà interagi', $data['message']);

        $this->em->clear();
        $likes = $this->em->getRepository(Like::class)->findBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);
        $this->assertCount(1, $likes);
    }

    public function testReciprocalPassDoesNotCreateMatch(): void
    {
        $this->doPass($this->bob, $this->alice);
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertFalse($data['match']);
        $this->assertSame('Like enregistré', $data['message']);

        $this->em->clear();
        $like = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);
        $pass = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible' => $this->alice->getId(),
        ]);

        $this->assertNotNull($like);
        $this->assertNotNull($pass);
        $this->assertFalse($like->getEstMatch());
        $this->assertFalse($pass->getEstMatch());
        $this->assertNull($this->findConversation($this->alice, $this->bob));
        $this->assertSame(0, $this->countMatchNotifications($this->alice));
        $this->assertSame(0, $this->countMatchNotifications($this->bob));
    }

    public function testReciprocalLikeCreatesMatchConversationNotificationsAndLiveEvents(): void
    {
        $first = $this->doLike($this->bob, $this->alice);
        $second = $this->doLike($this->alice, $this->bob);

        $this->assertFalse($first['match']);
        $this->assertTrue($second['match']);
        $this->assertSame('Bob', $second['message']);

        $this->em->clear();

        $likeBobToAlice = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible' => $this->alice->getId(),
        ]);
        $likeAliceToBob = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);
        $conversation = $this->findConversation($this->alice, $this->bob);
        $aliceNotif = $this->em->getRepository(Notification::class)->findOneBy([
            'utilisateur' => $this->alice->getId(),
            'typeNotification' => 'MATCH',
        ]);
        $bobNotif = $this->em->getRepository(Notification::class)->findOneBy([
            'utilisateur' => $this->bob->getId(),
            'typeNotification' => 'MATCH',
        ]);

        $this->assertNotNull($likeBobToAlice);
        $this->assertNotNull($likeAliceToBob);
        $this->assertTrue($likeBobToAlice->getEstMatch());
        $this->assertTrue($likeAliceToBob->getEstMatch());

        $this->assertNotNull($conversation);
        $this->assertFalse($conversation->isBloquee());

        $this->assertNotNull($aliceNotif);
        $this->assertNotNull($bobNotif);
        $this->assertSame('app', $aliceNotif->getCanal());
        $this->assertSame('app', $bobNotif->getCanal());
        $this->assertSame(1, $this->countMatchNotifications($this->alice));
        $this->assertSame(1, $this->countMatchNotifications($this->bob));
        $this->assertStringContainsString('Bob', $aliceNotif->getContenu());
        $this->assertStringContainsString('Alice', $bobNotif->getContenu());

        $this->assertCount(4, $this->capturedPusherEvents);

        $eventsByType = [];
        foreach ($this->capturedPusherEvents as [$channel, $event, $payload]) {
            $eventsByType[$event][] = [$channel, $payload];
        }

        $this->assertArrayHasKey('new-notification', $eventsByType);
        $this->assertArrayHasKey('new-match', $eventsByType);

        $this->assertCount(2, $eventsByType['new-notification']);
        $this->assertCount(2, $eventsByType['new-match']);

        $notificationChannels = array_map(fn($e) => $e[0], $eventsByType['new-notification']);
        sort($notificationChannels);
        $this->assertSame(
            ['private-user.' . $this->alice->getId(), 'private-user.' . $this->bob->getId()],
            $notificationChannels
        );

        foreach ($eventsByType['new-notification'] as [$channel, $payload]) {
            $this->assertSame('MATCH', $payload['type']);
            $this->assertArrayHasKey('id', $payload);
            $this->assertArrayHasKey('content', $payload);
            $this->assertArrayHasKey('created_at', $payload);
            $this->assertArrayHasKey('user_id', $payload);
        }

        $matchChannels = array_map(fn($e) => $e[0], $eventsByType['new-match']);
        sort($matchChannels);
        $this->assertSame(
            ['private-user-' . $this->alice->getId(), 'private-user-' . $this->bob->getId()],
            $matchChannels
        );

        foreach ($eventsByType['new-match'] as [$channel, $payload]) {
            $this->assertSame('Nouveau match !', $payload['message']);
            $this->assertArrayHasKey('user', $payload);
        }
    }

    public function testMatchNotificationRespectsUserPreferencesAndOnlyPushesEnabledUsers(): void
    {
        $parametres = new ParametresUtilisateur($this->bob);
        $parametres->setNotifMatchs(false);
        $parametres->setVisibiliteDistanceMax(null);
        $this->bob->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->doLike($this->bob, $this->alice);
        $this->doLike($this->alice, $this->bob);

        $this->em->clear();
        $this->assertSame(1, $this->countMatchNotifications($this->alice));
        $this->assertSame(0, $this->countMatchNotifications($this->bob));

        $this->assertCount(3, $this->capturedPusherEvents);

        $eventsByType = [];
        foreach ($this->capturedPusherEvents as [$channel, $event, $payload]) {
            $eventsByType[$event][] = [$channel, $payload];
        }

        $this->assertCount(1, $eventsByType['new-notification'] ?? []);
        $this->assertCount(2, $eventsByType['new-match'] ?? []);

        $this->assertSame(
            'private-user.' . $this->alice->getId(),
            $eventsByType['new-notification'][0][0]
        );

        $matchChannels = array_map(fn($e) => $e[0], $eventsByType['new-match']);
        sort($matchChannels);
        $this->assertSame(
            ['private-user-' . $this->alice->getId(), 'private-user-' . $this->bob->getId()],
            $matchChannels
        );
    }

    public function testPassCreatesPassEntity(): void
    {
        $data = $this->doPass($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Profil passé avec succès', $data['message']);

        $this->em->clear();
        $pass = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);

        $this->assertNotNull($pass);
        $this->assertSame('PASS', $pass->getType());
        $this->assertFalse($pass->getEstMatch());
    }

    public function testDuplicatePassRefreshesPassWithoutDuplication(): void
    {
        $this->doPass($this->alice, $this->bob);
        $data = $this->doPass($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertSame('Profil passé avec succès', $data['message']);

        $this->em->clear();
        $passes = $this->em->getRepository(Like::class)->findBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);

        $this->assertCount(1, $passes);
        $this->assertSame('PASS', $passes[0]->getType());
    }

    public function testLikeAfterPassConvertsPassToLike(): void
    {
        $this->doPass($this->alice, $this->bob);
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertFalse($data['match']);
        $this->assertSame('Like enregistré', $data['message']);

        $this->em->clear();
        $likes = $this->em->getRepository(Like::class)->findBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);

        $this->assertCount(1, $likes);
        $this->assertSame('LIKE', $likes[0]->getType());
    }

    public function testLikeAfterPassCanCreateMatch(): void
    {
        $this->doLike($this->bob, $this->alice);
        $this->doPass($this->alice, $this->bob);
        $data = $this->doLike($this->alice, $this->bob);

        $this->assertResponseIsSuccessful();
        $this->assertTrue($data['match']);
        $this->assertSame('Bob', $data['message']);

        $this->em->clear();
        $likeAliceToBob = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->alice->getId(),
            'cible' => $this->bob->getId(),
        ]);
        $likeBobToAlice = $this->em->getRepository(Like::class)->findOneBy([
            'emetteur' => $this->bob->getId(),
            'cible' => $this->alice->getId(),
        ]);

        $this->assertNotNull($likeAliceToBob);
        $this->assertNotNull($likeBobToAlice);
        $this->assertSame('LIKE', $likeAliceToBob->getType());
        $this->assertTrue($likeAliceToBob->getEstMatch());
        $this->assertTrue($likeBobToAlice->getEstMatch());
        $this->assertNotNull($this->findConversation($this->alice, $this->bob));
    }

    public function testNotificationsPageContainsLiveNotificationHookWithoutReload(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/notifications');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();

        $this->assertStringContainsString('channel.bind(\'new-notification\'', $content);
        $this->assertStringContainsString('id="notification-badge"', $content);
        $this->assertStringContainsString('id="notifications-unread-count"', $content);
        $this->assertStringContainsString('id="live-notification-toasts"', $content);
    }
}
