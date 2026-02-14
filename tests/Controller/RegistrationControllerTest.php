<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\Tools\SchemaTool;

class RegistrationControllerTest extends WebTestCase {

    private $client;
    private $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        // On crée le client une seule fois ici
        $this->client = static::createClient();

        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();

        // On s'assure que la structure est à jour
        $schemaTool->updateSchema($metadata, true);

        // Nettoyage des données
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('TRUNCATE TABLE utilisateur, user_like RESTART IDENTITY CASCADE');
    }

    // ==========================================
    //          CAS VALIDE (TOUT PASSE)
    // ==========================================

    public function testInscriptionToutValide() {
        $crawler = $this->client->request('GET', '/register');

        $form = $crawler->selectButton('Register')->form([
            'registration_form[pseudo]' => 'MonPseudoTest',
            'registration_form[email]' => 'test@example.com',
            'registration_form[age]' => 22,
            'registration_form[genre]' => 'HOMME',
            'registration_form[plainPassword][first]' => 'password123',
            'registration_form[plainPassword][second]' => 'password123',
        ]);

        $this->client->submit($form);
        $this->assertResponseRedirects(); // Succès

        $user = static::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => 'test@example.com']);

        $this->assertNotNull($user);
        $this->assertEquals('MonPseudoTest', $user->getPseudo());
        $this->assertEquals(22, $user->getAge());
        $this->assertEquals('HOMME', $user->getGenre());
        $this->assertNotEquals('password123', $user->getPassword(), "Sécurité: le MDP est en clair !");
    }

    // ==========================================
    //          CAS INVALIDES (ERREURS)
    // ==========================================

    public function testPseudoPasRenseigne() {
        $this->submitInvalid(['registration_form[pseudo]' => '']);
    }

    public function testMailPasRenseigne() {
        $this->submitInvalid(['registration_form[email]' => '']);
    }

    public function testMailInvalideFormat() {
        $this->submitInvalid(['registration_form[email]' => 'mauvais-format']);
    }

    public function testAgePasRenseigne() {
        $this->submitInvalid(['registration_form[age]' => '']);
    }

    public function testAgeAvecLettre() {
        $this->submitInvalid(['registration_form[age]' => 'ABC']);
    }

    public function testAgeTropJeune() {
        $this->submitInvalid(['registration_form[age]' => 10]);
    }

    public function testGenrePasRenseigne() {
        $this->submitInvalid(['registration_form[genre]' => '']);
    }

    public function testGenreInvalideAnimal() {
        $this->submitInvalid(['registration_form[genre]' => 'ANIMAL']);
    }

    public function testMotDePassePasRenseigne() {
        $this->submitInvalid([
            'registration_form[plainPassword][first]' => '',
            'registration_form[plainPassword][second]' => ''
        ]);
    }

    public function testMotDePasseTropCourt() {
        $this->submitInvalid([
            'registration_form[plainPassword][first]' => '123',
            'registration_form[plainPassword][second]' => '123'
        ]);
    }

    /**
     * Helper pour centraliser les tests d'erreurs
     */
    private function submitInvalid(array $overrides) {
        $crawler = $this->client->request('GET', '/register');

        $defaultValues = [
            'registration_form[pseudo]' => 'TestUser',
            'registration_form[email]' => 'error@test.com',
            'registration_form[age]' => 25,
            'registration_form[genre]' => 'HOMME',
            'registration_form[plainPassword][first]' => 'password123',
            'registration_form[plainPassword][second]' => 'password123',
        ];

        $form = $crawler->selectButton('Register')->form(array_merge($defaultValues, $overrides));
        $this->client->submit($form);

        // On s'attend à ce que le serveur renvoie une erreur (422) et ne redirige pas
        $this->assertResponseStatusCodeSame(422);
    }
}
