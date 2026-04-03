<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Entity\CentreInteret;
use App\Entity\UtilisateurCentreInteret;
use App\Repository\UtilisateurRepository;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProfileControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private string $testUserEmail;
    private string $centreNom;
    private int $testUserId;
    private int $centreId;

    /**
     * @throws \DateMalformedStringException
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->client = ProfileControllerTest::createClient();
        $this->testUserEmail = 'test+'.uniqid('', true).'@example.com';
        $this->centreNom = 'Sport-'.uniqid();

        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        // Met à jour le schéma
        $schemaTool->updateSchema($metadata);

        // Nettoyage des données
        $connection = $entityManager->getConnection();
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

        // Création utilisateur test
        $user = $this->createTestUser($entityManager, [
            'email' => $this->testUserEmail,
            'prenom' => 'Tester',
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
        $this->testUserId = (int) $user->getId();

        // Création centre d'intérêt
        $centre = new CentreInteret();
        $centre->setNom($this->centreNom);
        $entityManager->persist($centre);

        $entityManager->flush();
        $this->centreId = (int) $centre->getId();
    }

    private function loginUser(): void
    {
        $user = ProfileControllerTest::getContainer()
            ->get(UtilisateurRepository::class)
            ->find($this->testUserId);

        $this->client->loginUser($user);
    }


    // TEST 1 : Accès non authentifié

    public function testAccessDeniedWhenNotLogged(): void
    {
        $this->client->request('GET', '/profile');

        // Ton routeur montre /signin
        $this->assertResponseRedirects('/signin');
    }


    // TEST 2 : Modification profil

    public function testUpdateProfile(): void
    {
        $this->loginUser();

        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();
        $centre = $entityManager->getRepository(CentreInteret::class)->find($this->centreId);
        $user = $entityManager->getRepository(Utilisateur::class)->find($this->testUserId);

        $uci = new UtilisateurCentreInteret($user, $centre);
        $user->addUtilisateurCentreInteret($uci);
        $entityManager->persist($uci);
        $entityManager->flush();

        $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();

        // Soumission avec les champs de formulaire complets
        $this->client->submitForm('profile_form[save]', [
            'profile_form[prenom]' => 'NewPseudo',
            'profile_form[ville]' => 'Paris',
            'profile_form[description]' => 'Nouvelle description',
            'profile_form[latitude]' => '48.8566',
            'profile_form[longitude]' => '2.3522',
        ]);

        $this->assertResponseRedirects('/profile');
        $this->client->followRedirect();

        // Refresh user to get updated data from DB
        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();
        $user = $entityManager->getRepository(Utilisateur::class)->find($this->testUserId);
        $entityManager->refresh($user);

        $this->assertSame('NewPseudo', $user->getPrenom());
        $this->assertSame('Paris', $user->getVille());
    }

    public function testProfilePageKeepsExistingCityCoordinatesWhenUntouched(): void
    {
        $this->loginUser();

        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();
        $user = $entityManager->getRepository(Utilisateur::class)->find($this->testUserId);

        $user->setVille('Lyon');
        $user->setLocation('POINT(4.8357 45.764)');

        $this->client->loginUser($user);
        $this->client->request('GET', '/profile');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('data-ville-validee="true"', $content);
        $this->assertStringContainsString('id="input-latitude"', $content);
        $this->assertStringContainsString('value="45.764"', $content);
        $this->assertStringContainsString('id="input-longitude"', $content);
        $this->assertStringContainsString('value="4.8357"', $content);
    }


    // TEST 3 : Ajouter centre d'intérêt
    public function testAddCentreInteret(): void
    {
        $this->loginUser();

        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();

        $centre = $entityManager
            ->getRepository(CentreInteret::class)
            ->find($this->centreId);

        $this->client->request('POST', '/profile/centre-interet/add/' . $centre->getId());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/json');

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($data['success'] ?? false);

        // Reload user proprement
        $user = $entityManager->getRepository(Utilisateur::class)->find($this->testUserId);
        $entityManager->refresh($user);

        $this->assertCount(1, $user->getUtilisateurCentresInteret());
    }


    // TEST 4 : Supprimer centre
    public function testRemoveCentreInteret(): void
    {
        $this->loginUser();

        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();

        $centre = $entityManager->getRepository(CentreInteret::class)
            ->find($this->centreId);

        // Create a second centre so we can remove one
        $centre2 = new CentreInteret();
        $centre2->setNom('Art-'.uniqid());
        $entityManager->persist($centre2);

        $user = $entityManager->getRepository(Utilisateur::class)
            ->find($this->testUserId);

        $uci = new UtilisateurCentreInteret($user, $centre);
        $user->addUtilisateurCentreInteret($uci);
        $entityManager->persist($uci);

        $uci2 = new UtilisateurCentreInteret($user, $centre2);
        $user->addUtilisateurCentreInteret($uci2);
        $entityManager->persist($uci2);

        $entityManager->flush();

        $entityManager->clear();

        // Recharger le user proprement
        $user = $entityManager->getRepository(Utilisateur::class)
            ->find($this->testUserId);

        // Relogin avec user à jour
        $this->client->loginUser($user);

        $this->client->request('POST', '/profile/centre-interet/remove/' . $centre->getId());

        $this->assertResponseIsSuccessful();
    }


    // TEST 5 : Suppression photo inexistante
    public function testDeleteNonExistingPhoto(): void
    {
        $this->loginUser();

        $this->client->request('GET', '/profile/photo/delete/fake.jpg');


        $this->assertResponseRedirects('/profile');
    }
}
