<?php

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Doctrine\ORM\Tools\SchemaTool;

final class ResetPasswordControllerTest extends WebTestCase
{
    private $client;

    /**
     * Cette méthode s'exécute avant CHAQUE test.
     */
    protected function setUp(): void
    {
        $this->client = static::createClient();

        // 1. Réinitialisation complète de la base de données de test
        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        // On supprime et on recrée le schéma
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        // 2. Création de l'utilisateur de test
        $user = new Utilisateur();
        $user->setEmail('test@example.com');
        $user->setPseudo('Tester');
        $user->setAge(25);
        $user->setGenre('HOMME');
        $user->setMotDePasse('old_password_secure'); // Vérifiez que cette méthode existe dans votre entité (ou setPassword)

        $entityManager->persist($user);
        $entityManager->flush();
    }

    // --- TEST 1 : L'email n'existe pas ---
    public function testRequestInvalidEmail(): void
    {
        $this->client->request('GET', '/reset-password/');

        $this->client->submitForm('ENVOYER CODE', [
            'email' => 'inconnu@example.com'
        ]);

        $this->assertResponseRedirects('/reset-password/');
        $this->client->followRedirect();

        // Vérification de la classe d'erreur (Tailwind)
        $this->assertSelectorExists('.text-red-600');
    }

    // --- TEST 2 : Email valide + OTP Erroné ---
    public function testVerifyInvalidOtp(): void
    {
        // 1. Demande avec bon email
        $this->client->request('GET', '/reset-password/');
        $this->client->submitForm('ENVOYER CODE', [
            'email' => 'test@example.com'
        ]);

        $this->assertResponseRedirects('/reset-password/verify');
        $this->client->followRedirect();

        // 2. Mauvais OTP
        $this->client->submitForm('VÉRIFIER', [
            'otp' => '000000'
        ]);

        $this->assertResponseRedirects('/reset-password/verify');
        $this->client->followRedirect();
        $this->assertSelectorExists('.text-red-600');
    }

    // --- TEST 3 : Email valide + OTP Correct ---
    public function testVerifyValidOtp(): void
    {
        $this->client->request('GET', '/reset-password/');
        $this->client->submitForm('ENVOYER CODE', [
            'email' => 'test@example.com'
        ]);

        // Récupération de l'OTP en session
        $session = $this->client->getRequest()->getSession();
        $realOtp = $session->get('reset_password_otp');

        $this->client->request('POST', '/reset-password/verify', [
            'otp' => $realOtp
        ]);

        $this->assertResponseRedirects('/reset-password/reset');
    }

    // --- TEST 4 : Nouveau mot de passe trop court ---
    public function testPasswordTooShort(): void
    {
        $this->simulateVerifiedOtp();

        $this->client->submitForm('RÉINITIALISER', [
            'new_password' => '123',
            'confirm_password' => '123'
        ]);

        $this->assertResponseRedirects('/reset-password/reset');
        $this->client->followRedirect();
        $this->assertSelectorExists('.text-red-600');
    }

    // --- TEST 5 : Mots de passe qui ne correspondent pas ---
    public function testPasswordsMismatch(): void
    {
        $this->simulateVerifiedOtp();

        $this->client->submitForm('RÉINITIALISER', [
            'new_password' => 'password123',
            'confirm_password' => 'password456'
        ]);

        $this->assertResponseRedirects('/reset-password/reset');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.text-red-600', 'ne correspondent pas');
    }

    // --- TEST 6 : Succès complet ---
    public function testResetSuccess(): void
    {
        $this->simulateVerifiedOtp();

        $this->client->submitForm('RÉINITIALISER', [
            'new_password' => 'NewSecurePass123',
            'confirm_password' => 'NewSecurePass123'
        ]);

        $this->assertResponseRedirects('/reset-password/success');

        // Vérification en BDD
        $user = static::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => 'test@example.com']);

        // CORRECTION ICI : Utilisation de getPassword() au lieu de getMotDePasse()
        // getPassword() est la méthode standard de l'interface UserInterface de Symfony
        $this->assertNotEquals('old_password_secure', $user->getPassword());
    }

    // --- TEST 7 : Lien "Renvoyer le code" ---
    public function testResendRoute(): void
    {
        $this->client->request('POST', '/reset-password/request', ['email' => 'test@example.com']);
        $this->client->request('GET', '/reset-password/resend');

        $this->assertResponseRedirects('/reset-password/verify');
        $this->client->followRedirect();

        // Vérifie la présence d'un message de succès (bleu)
        $this->assertSelectorExists('.bg-blue-50');
    }

    // --- TEST 8 : Sécurité (Workflow) ---
    public function testWorkflowSecurity(): void
    {
        $this->client->request('GET', '/reset-password/reset');
        $this->assertResponseRedirects('/reset-password/verify');
    }

    /**
     * Helper pour sauter les étapes
     */
    private function simulateVerifiedOtp(): void
    {
        $this->client->request('POST', '/reset-password/request', ['email' => 'test@example.com']);

        $session = $this->client->getRequest()->getSession();
        $session->set('otp_verified', true);
        $session->save();

        $this->client->request('GET', '/reset-password/reset');
    }
}
