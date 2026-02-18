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

    /**
     * @throws \DateMalformedStringException
     */
    protected function setUp(): void
    {
        $this->client = ProfileControllerTest::createClient();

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
        $this->createTestUser($entityManager, [
            'email' => 'test@example.com',
            'prenom' => 'Tester',
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        // Création centre d'intérêt
        $centre = new CentreInteret();
        $centre->setNom('Sport');
        $entityManager->persist($centre);

        $entityManager->flush();
    }

    private function loginUser(): void
    {
        $user = ProfileControllerTest::getContainer()
            ->get(UtilisateurRepository::class)
            ->findOneBy(['email' => 'test@example.com']);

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

        $crawler = $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();

        // Soumission via le name du bouton (plus fiable)
        $this->client->submitForm('profile_form[save]', [
            'profile_form[prenom]' => 'NewPseudo',
            'profile_form[ville]' => 'Paris',
            'profile_form[description]' => 'Nouvelle description',
        ]);

        $this->assertResponseRedirects('/profile');
        $this->client->followRedirect();

        $user = ProfileControllerTest::getContainer()
            ->get(UtilisateurRepository::class)
            ->findOneBy(['email' => 'test@example.com']);

        $this->assertSame('NewPseudo', $user->getPrenom());
        $this->assertSame('Paris', $user->getVille());
    }


    // TEST 3 : Ajouter centre d'intérêt
    public function testAddCentreInteret(): void
    {
        $this->loginUser();

        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();

        $centre = $entityManager
            ->getRepository(CentreInteret::class)
            ->findOneBy(['nom' => 'Sport']);

        $this->client->request('POST', '/profile/centre-interet/add/' . $centre->getId());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/json');

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($data['success'] ?? false);

        // Reload user proprement
        $user = $entityManager->getRepository(Utilisateur::class)->findOneBy(['email' => 'test@example.com']);
        $entityManager->refresh($user);

        $this->assertCount(1, $user->getUtilisateurCentresInteret());
    }


    // TEST 4 : Supprimer centre
    public function testRemoveCentreInteret(): void
    {
        $this->loginUser();

        $entityManager = ProfileControllerTest::getContainer()->get('doctrine')->getManager();

        $centre = $entityManager->getRepository(CentreInteret::class)
            ->findOneBy(['nom' => 'Sport']);

        $user = $entityManager->getRepository(Utilisateur::class)
            ->findOneBy(['email' => 'test@example.com']);

        $uci = new UtilisateurCentreInteret($user, $centre);
        $user->addUtilisateurCentreInteret($uci);

        $entityManager->persist($uci);
        $entityManager->flush();

        $entityManager->clear();

        // Recharger le user proprement
        $user = $entityManager->getRepository(Utilisateur::class)
            ->findOneBy(['email' => 'test@example.com']);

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
