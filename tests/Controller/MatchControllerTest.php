<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Like;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MatchControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $schemaTool = new SchemaTool($this->em);
        $schemaTool->updateSchema($this->em->getMetadataFactory()->getAllMetadata());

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
    }

    private function createMatch(Utilisateur $a, Utilisateur $b): void
    {
        $likeAB = new Like($a, $b);
        $likeAB->setType('LIKE');
        $likeAB->setEstMatch(true);

        $likeBA = new Like($b, $a);
        $likeBA->setType('LIKE');
        $likeBA->setEstMatch(true);

        $this->em->persist($likeAB);
        $this->em->persist($likeBA);
        $this->em->flush();
    }

    public function testMatchesPageShowsOnlyReciprocalLikesAndChatLink(): void
    {
        $userA = $this->createTestUser($this->em, ['email' => 'a@test.com', 'prenom' => 'Adham']);
        $userB = $this->createTestUser($this->em, ['email' => 'b@test.com', 'prenom' => 'Basma']);
        $userC = $this->createTestUser($this->em, ['email' => 'c@test.com', 'prenom' => 'Celine']);

        $this->createMatch($userA, $userB);

        $likeAC = new Like($userA, $userC);
        $likeAC->setType('LIKE');
        $likeAC->setEstMatch(false);
        $this->em->persist($likeAC);
        $this->em->flush();

        $this->client->loginUser($userA);
        $crawler = $this->client->request('GET', '/matches');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Basma', $this->client->getResponse()->getContent());
        $this->assertStringNotContainsString('Celine', $this->client->getResponse()->getContent());

        $link = $crawler->filter('a[href*="/chat/"]')->first();
        $this->assertGreaterThan(0, $link->count());
    }

    public function testMatchesPageResetsUnreadMatchBadgeAfterConsultation(): void
    {
        $user = $this->createTestUser($this->em, ['email' => 'badge@test.com', 'prenom' => 'Badge']);

        $notification = new Notification($user, 'MATCH', 'Nouveau match');
        $this->em->persist($notification);
        $this->em->flush();

        $this->client->loginUser($user);

        $this->client->request('GET', '/settings');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#match-badge', '1');

        $this->client->request('GET', '/matches');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#match-badge.hidden');

        $this->em->clear();
        $notificationReloaded = $this->em->getRepository(Notification::class)->find($notification->getId());
        $this->assertNotNull($notificationReloaded);
        $this->assertTrue($notificationReloaded->isLu());

        $this->client->request('GET', '/settings');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#match-badge.hidden');
    }

    public function testMatchesPageContainsLinksToPublicProfile(): void
    {
        $userA = $this->createTestUser($this->em, ['email' => 'profile-a@test.com', 'prenom' => 'AliceMatch']);
        $userB = $this->createTestUser($this->em, ['email' => 'profile-b@test.com', 'prenom' => 'BobMatch']);

        $this->createMatch($userA, $userB);

        $this->client->loginUser($userA);
        $this->client->request('GET', '/matches');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('/profil/' . $userB->getId(), $content);
        $this->assertStringContainsString('Voir le profil', $content);
    }
}
