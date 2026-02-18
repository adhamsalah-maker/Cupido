<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SignInControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private $entityManager;

    protected function setUp(): void
    {
        $this->client = SignInControllerTest::createClient();
        $this->entityManager = SignInControllerTest::getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();

        // Met à jour le schéma
        $schemaTool->updateSchema($metadata);

        // Nettoyage des données
        $connection = $this->entityManager->getConnection();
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


    // PAGE SIGNIN CHARGE

    public function testIndex(): void
    {
        $this->client->request('GET', '/signin');
        $this->assertResponseIsSuccessful();
    }



    private function login(string $email): void
    {
        $this->client->request('GET', '/signin');

        $this->client->submitForm("S'AUTHENTIFIER", [
            'email' => $email,
            'password' => 'Test123!',
        ]);
    }



    // UTILISATEUR ACTIF
    public function testLoginActifUser(): void
    {
        $this->createTestUser($this->entityManager, ['email' => 'actif@test.com', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->login('actif@test.com');

        $this->assertResponseRedirects('/discover');
    }


    // EN ATTENTE VALIDATION (BLOQUE)
    public function testLoginEnAttenteValidation(): void
    {
        $this->createTestUser($this->entityManager, [
            'email' => 'validation@test.com',
            'statutCompte' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION
        ]);

        $this->login('validation@test.com');

        $this->assertResponseRedirects('/signin');
        $this->client->followRedirect();

        $this->assertSelectorTextContains('body', 'en cours de validation');
    }


    // BLOQUE
    public function testLoginBlockedUser(): void
    {
        $this->createTestUser($this->entityManager, [
            'email' => 'blocked@test.com',
            'statutCompte' => Utilisateur::STATUT_BLOQUE
        ]);

        $this->login('blocked@test.com');

        $this->assertResponseRedirects('/signin');
        $this->client->followRedirect();

        $this->assertSelectorTextContains('body', 'compte est bloqué');
    }

    // SUPPRIME
    public function testLoginDeletedUser(): void
    {
        $this->createTestUser($this->entityManager, [
            'email' => 'deleted@test.com',
            'statutCompte' => Utilisateur::STATUT_SUPPRIME
        ]);

        $this->login('deleted@test.com');

        $this->assertResponseRedirects('/signin');
        $this->client->followRedirect();

        $this->assertSelectorTextContains('body', 'a été supprimé');
    }
}
