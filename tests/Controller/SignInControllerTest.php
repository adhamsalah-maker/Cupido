<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SignInControllerTest extends WebTestCase
{
    private $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }


    // PAGE SIGNIN CHARGE

    public function testIndex(): void
    {
        $this->client->request('GET', '/signin');
        $this->assertResponseIsSuccessful();
    }

    // HELPER CREATION UTILISATEUR
    private function createUser(string $email, string $statut): void
    {
        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new Utilisateur();
        $user->setEmail($email);
        $user->setPseudo('TestUser');
        $user->setAge(25);
        $user->setGenre('HOMME');
        $user->setStatutCompte($statut);

        $hashedPassword = $passwordHasher->hashPassword($user, 'password123');
        $user->setMotDePasse($hashedPassword);

        $entityManager->persist($user);
        $entityManager->flush();
    }

    private function login(string $email): void
    {
        $this->client->request('GET', '/signin');

        $this->client->submitForm("S'AUTHENTIFIER", [
            'email' => $email,
            'password' => 'password123',
        ]);
    }



    // UTILISATEUR ACTIF
    public function testLoginActifUser(): void
    {
        $this->createUser('actif@test.com', Utilisateur::STATUT_ACTIF);

        $this->login('actif@test.com');

        $this->assertResponseRedirects('/dashboard');
    }


    // EN ATTENTE VALIDATION (BLOQUE)
    public function testLoginEnAttenteValidation(): void
    {
        $this->createUser(
            'validation@test.com',
            Utilisateur::STATUT_EN_ATTENTE_VALIDATION
        );

        $this->login('validation@test.com');

        $this->assertResponseRedirects('/signin');
        $this->client->followRedirect();

        $this->assertSelectorTextContains('body', 'en cours de validation');
    }


    // BLOQUE
    public function testLoginBlockedUser(): void
    {
        $this->createUser(
            'blocked@test.com',
            Utilisateur::STATUT_BLOQUE
        );

        $this->login('blocked@test.com');

        $this->assertResponseRedirects('/signin');
        $this->client->followRedirect();

        $this->assertSelectorTextContains('body', 'compte est bloqué');
    }

    // SUPPRIME
    public function testLoginDeletedUser(): void
    {
        $this->createUser(
            'deleted@test.com',
            Utilisateur::STATUT_SUPPRIME
        );

        $this->login('deleted@test.com');

        $this->assertResponseRedirects('/signin');
        $this->client->followRedirect();

        $this->assertSelectorTextContains('body', 'a été supprimé');
    }
}
