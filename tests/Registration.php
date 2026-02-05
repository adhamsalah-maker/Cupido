<?php

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Repository\UtilisateurRepository;

class AuthentificationTest extends WebTestCase {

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

        $this->assertResponseRedirects('/home');

        $user = static::getContainer()
        ->get(UtilisateurRepository::class)
        ->findOneBy(['email' => 'test@example.com']);

        $this->assertNotNull($user);
        $this->assertEquals('MonPseudoTest', $user->getPseudo());
    }
}
