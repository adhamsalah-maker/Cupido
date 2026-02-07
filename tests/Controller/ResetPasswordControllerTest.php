<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ResetPasswordControllerTest extends WebTestCase
{

    // A FAIRE :
    //creation de fonction pour tester si le mail est vaide si il exite dans la bdd
        // le test dereset de password ( avec un mail de test )
        // regarder avec le otp erroné si il ya bien le message d erreur attendu
        // meme chose avec l otp correct et verifier qu on est bien rediriger vers la page
        //je dois set un nouveau mot de passe et verifier si il ya bien les contraintes ( les carateres tout ça )
        // tester le routresend
        //quand out est bien correct on se redirige vers reset-password/success
        //il faut tester que l utilisateur ne pas pas aller vers une etape seulement si il etait dans la bonne juste avant


    // cas de Test : le mail n'existe pas dans la base de donnée
//    public function testInvalidEmail(): void
//    {
//        $client = static::createClient();
//        $client->request('POST', '/reset-password/request', ['email' => 'inconnu@example.com']);
//
//        $this->assertResponseRedirects('/reset-password/');
//        $client->followRedirect();
//        $this->assertSelectorTextContains('.alert-danger', 'Pas de compte associé');
//
//        //Test de reset de password OPT et contraintes
//        public function testFullResetPassword(): void
//        {
//            $client = static::createClient();
//
//            // Demande de reinitialisation cas email invalide
//            $client->request('POST', '/reset-password/request', ['email' => 'test@example.com']);
//            $this->assertResponseRedirects('/reset-password/verify');
//            $client->followRedirect();
//
//            // Cas opt erroné
//            $client->submitForm('Vérifier', ['otp' => '000000']);
//            $this->assertResponseRedirects('/reset-password/verify');
//            $client->followRedirect();
//            $this->assertSelectorTextContains('.alert-danger', 'code OTP incorrect');
//        }
//            // Cas opt correct ( recuperer le vrai cod dans la session )
//            $session = $cleint->getRequest
//    }



}
/*
 <?php

 namespace App\Tests\Controller;

 use App\Entity\Utilisateur;
 use App\Repository\UtilisateurRepository;
 use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
 use Doctrine\ORM\Tools\SchemaTool;

 final class ResetPasswordControllerTest extends WebTestCase
 {
     private $client;

     protected function setUp(): void
     {
         $this->client = static::createClient();

         // Réinitialisation de la base de données
         $entityManager = static::getContainer()->get('doctrine')->getManager();
         $schemaTool = new SchemaTool($entityManager);
         $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
         $schemaTool->dropSchema($metadata);
         $schemaTool->createSchema($metadata);

         // Création de l'utilisateur de test
         $user = new Utilisateur();
         $user->setEmail('test@example.com');
         $user->setPseudo('Tester');
         $user->setAge(25);
         $user->setGenre('HOMME');
         $user->setMotDePasse('old_password');

         $entityManager->persist($user);
         $entityManager->flush();
     }

     // 1. Test Email invalide
     public function testRequestEmailNotFound(): void
     {
         $this->client->request('POST', '/reset-password/request', ['email' => 'inconnu@example.com']);
         $this->assertResponseRedirects('/reset-password/');
         $this->client->followRedirect();
         $this->assertSelectorTextContains('.alert-danger', 'Aucun compte associé');
     }

     // 2. Test OTP erroné
     public function testVerifyInvalidOtp(): void
     {
         // On initialise la session avec une demande
         $this->client->request('POST', '/reset-password/request', ['email' => 'test@example.com']);

         $this->client->request('POST', '/reset-password/verify', ['otp' => '000000']);
         $this->assertResponseRedirects('/reset-password/verify');
         $this->client->followRedirect();
         $this->assertSelectorTextContains('.alert-danger', 'Le code OTP est incorrect');
     }

     // 3. Test OTP correct (redirection vers reset)
     public function testVerifyValidOtp(): void
     {
         $this->client->request('POST', '/reset-password/request', ['email' => 'test@example.com']);

         $session = $this->client->getRequest()->getSession();
         $realOtp = $session->get('reset_password_otp');

         $this->client->request('POST', '/reset-password/verify', ['otp' => $realOtp]);
         $this->assertResponseRedirects('/reset-password/reset');
     }

     // 4. Test Contrainte : Mot de passe trop court
     public function testPasswordTooShort(): void
     {
         $this->simulateVerifiedOtp();

         $this->client->request('POST', '/reset-password/reset', [
             'new_password' => '123',
             'confirm_password' => '123'
         ]);
         $this->assertResponseRedirects('/reset-password/reset');
         $this->client->followRedirect();
         $this->assertSelectorTextContains('.alert-danger', 'au moins 6 caractères');
     }

     // 5. Test Contrainte : Mots de passe non identiques
     public function testPasswordsDoNotMatch(): void
     {
         $this->simulateVerifiedOtp();

         $this->client->request('POST', '/reset-password/reset', [
             'new_password' => 'password123',
             'confirm_password' => 'different'
         ]);
         $this->assertResponseRedirects('/reset-password/reset');
         $this->client->followRedirect();
         $this->assertSelectorTextContains('.alert-danger', 'ne correspondent pas');
     }

     // 6. Test Route Resend
     public function testResendRoute(): void
     {
         $this->client->request('POST', '/reset-password/request', ['email' => 'test@example.com']);
         $this->client->request('GET', '/reset-password/resend');

         $this->assertResponseRedirects('/reset-password/verify');
         $this->client->followRedirect();
         $this->assertSelectorTextContains('.alert-success', 'Code OTP envoyé');
     }

     // 7. Test Succès Final
     public function testResetSuccess(): void
     {
         $this->simulateVerifiedOtp();

         $this->client->request('POST', '/reset-password/reset', [
             'new_password' => 'newpassword123',
             'confirm_password' => 'newpassword123'
         ]);

         $this->assertResponseRedirects('/reset-password/success');

         // Vérification en BDD
         $user = static::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => 'test@example.com']);
         $this->assertNotEquals('old_password', $user->getMotDePasse());
     }

     // 8. Test Sécurité Workflow (Accès direct interdit)
     public function testWorkflowSecurity(): void
     {
         // Accès direct à reset sans OTP
         $this->client->request('GET', '/reset-password/reset');
         $this->assertResponseRedirects('/reset-password/verify');
     }

     /**
      * Helper pour simuler un OTP déjà vérifié en session
      * Évite de refaire tout le process pour les tests de mot de passe

     private function simulateVerifiedOtp(): void
     {
         $this->client->request('POST', '/reset-password/request', ['email' => 'test@example.com']);
         $session = $this->client->getRequest()->getSession();
         $session->set('otp_verified', true);
         $session->save();
     }
 }

 */
