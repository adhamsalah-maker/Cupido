<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Repository\UtilisateurRepository;

class RegistrationControllerTest extends WebTestCase {

    public function testAuthentification() {
        $client = static::createClient();

        // Set up database schema after client is created
        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $schemaTool = new \Doctrine\ORM\Tools\SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $crawler = $client->request('GET', '/register');

        /*$form = $crawler->selectButton('Register')->form([
            'registration_form[email]' => 'test@example.com',
            'registration_form[plainPassword]' => 'password123',
            'registration_form[pseudo]' => 'pseudo',
            'registration_form[age]' => 18,
            'registration_form[genre]' => 'Male',
        ]);*/
        $form = $crawler->selectButton('Register')->form([
                    'registration_form[pseudo]' => 'MonPseudoTest',
                    'registration_form[email]' => 'test@example.com',
                    'registration_form[age]' => 22,
                    'registration_form[genre]' => 'HOMME', // Valeur technique du choix
                    'registration_form[plainPassword][first]' => 'password123', // Premier champ du RepeatedType
                    'registration_form[plainPassword][second]' => 'password123', // Second champ du RepeatedType
                ]);

        $client->submit($form);
        //Vérification de redirection
        $this->assertResponseRedirects('/register/identity');

        // Récupération de l'utilisateur depuis le repository
        $user = static::getContainer()
        ->get(UtilisateurRepository::class)
        ->findOneBy(['email' => 'test@example.com']);


        // --- SECTION DES VERIFICATIONS ---

        $this->assertNotNull($user, "L'utilisateur n'a pas été trouvé en base de donnée.");
        $this->assertEquals('MonPseudoTest', $user->getPseudo(), "Le pseudo ne correspond pas.");
        $this->assertEquals('test@example.com', $user->getEmail(), "L'adresse email ne correspond pas.");
        $this->assertEquals(22, $user->getAge(), "L'âge enregistré est incorrect.");
        $this->assertEquals('HOMME', $user->getGenre(), "Le genre enregistré est incorrect.");
        $this->assertNotEmpty($user->getPassword(), "Le mot de passe n'a pas été enregistré.");
        $this->assertNotEquals('password123', $user->getPassword(), "Le mot de passe ne doit pas être stocké en clair.");
    }
}
