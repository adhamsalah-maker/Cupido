<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Conversation;
use App\Entity\Like;
use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicProfileControllerTest extends WebTestCase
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

    public function testPublicProfileRedirectsWhenUnauthenticated(): void
    {
        $target = $this->createTestUser($this->em, [
            'email' => 'target-public@test.com',
            'prenom' => 'TargetPublic',
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $this->client->request('GET', '/profil/' . $target->getId());

        $this->assertResponseRedirects('/signin');
    }

    public function testVisibleProfilePageShowsPhotosAndReportLink(): void
    {
        $viewer = $this->createTestUser($this->em, [
            'email' => 'viewer-public@test.com',
            'prenom' => 'ViewerPublic',
            'genre' => 'HOMME',
            'age' => 25,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
        $target = $this->createTestUser($this->em, [
            'email' => 'target-visible@test.com',
            'prenom' => 'TargetVisible',
            'genre' => 'FEMME',
            'age' => 26,
            'description' => 'Profil visible complet',
            'ville' => 'Nancy',
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $target->setPhotoProfil('main.jpg');
        $target->setPhotos(['main.jpg', 'gallery-1.jpg', 'gallery-2.jpg']);
        $this->em->flush();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/profil/' . $target->getId());

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('TargetVisible', $content);
        $this->assertStringContainsString('Profil visible complet', $content);
        $this->assertStringContainsString('main.jpg', $content);
        $this->assertStringContainsString('gallery-1.jpg', $content);
        $this->assertStringContainsString('/profil/' . $target->getId() . '/signaler', $content);
    }

    public function testOwnPublicProfileRedirectsToPrivateProfilePage(): void
    {
        $viewer = $this->createTestUser($this->em, [
            'email' => 'self-public@test.com',
            'prenom' => 'SelfPublic',
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/profil/' . $viewer->getId());

        $this->assertResponseRedirects('/profile');
    }

    public function testInvisibleProfileIsForbiddenWithoutConversationOrMatch(): void
    {
        $viewer = $this->createTestUser($this->em, [
            'email' => 'viewer-invisible@test.com',
            'prenom' => 'ViewerInvisible',
            'genre' => 'HOMME',
            'age' => 25,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
        $target = $this->createTestUser($this->em, [
            'email' => 'target-invisible@test.com',
            'prenom' => 'TargetInvisible',
            'genre' => 'FEMME',
            'age' => 26,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $params = new ParametresUtilisateur($target);
        $params->setVisibiliteProfil(ParametresUtilisateur::VISIBILITE_INVISIBLE);
        $target->setParametres($params);
        $this->em->persist($params);
        $this->em->flush();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/profil/' . $target->getId());

        $this->assertResponseStatusCodeSame(403);
    }

    public function testConversationParticipantCanAccessProfileEvenIfInvisible(): void
    {
        $viewer = $this->createTestUser($this->em, [
            'email' => 'viewer-conv@test.com',
            'prenom' => 'ViewerConv',
            'genre' => 'HOMME',
            'age' => 25,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
        $target = $this->createTestUser($this->em, [
            'email' => 'target-conv@test.com',
            'prenom' => 'TargetConv',
            'genre' => 'FEMME',
            'age' => 26,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $params = new ParametresUtilisateur($target);
        $params->setVisibiliteProfil(ParametresUtilisateur::VISIBILITE_INVISIBLE);
        $target->setParametres($params);
        $this->em->persist($params);

        $conversation = new Conversation($viewer, $target);
        $this->em->persist($conversation);
        $this->em->flush();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/profil/' . $target->getId());

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Envoyer un message', $this->client->getResponse()->getContent());
    }

    public function testMatchedUserCanAccessProfileEvenIfInvisible(): void
    {
        $viewer = $this->createTestUser($this->em, [
            'email' => 'viewer-match@test.com',
            'prenom' => 'ViewerMatch',
            'genre' => 'HOMME',
            'age' => 25,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
        $target = $this->createTestUser($this->em, [
            'email' => 'target-match@test.com',
            'prenom' => 'TargetMatch',
            'genre' => 'FEMME',
            'age' => 26,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $params = new ParametresUtilisateur($target);
        $params->setVisibiliteProfil(ParametresUtilisateur::VISIBILITE_INVISIBLE);
        $target->setParametres($params);
        $this->em->persist($params);

        $likeAB = new Like($viewer, $target);
        $likeAB->setType('LIKE');
        $likeAB->setEstMatch(true);

        $likeBA = new Like($target, $viewer);
        $likeBA->setType('LIKE');
        $likeBA->setEstMatch(true);

        $this->em->persist($likeAB);
        $this->em->persist($likeBA);
        $this->em->flush();

        $this->client->loginUser($viewer);
        $this->client->request('GET', '/profil/' . $target->getId());

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('TargetMatch', $this->client->getResponse()->getContent());
    }
}
