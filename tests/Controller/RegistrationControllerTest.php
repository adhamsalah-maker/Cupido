<?php

namespace App\Tests\Controller;

use App\Entity\CentreInteret;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Repository\UtilisateurRepository;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\Tools\SchemaTool;

class RegistrationControllerTest extends WebTestCase {

    use TestUserTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        // On crée le client une seule fois ici
        $this->client = static::createClient();

        $entityManager = static::getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        // On s'assure que la structure est à jour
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

        // Création d'un centre d'intérêt pour les tests
        $ci = new CentreInteret();
        $ci->setNom('Sport');
        $entityManager->persist($ci);
        $entityManager->flush();
    }

    // ==========================================
    //          CAS VALIDE (TOUT PASSE)
    // ==========================================

    public function testInscriptionToutValide() {
        $crawler = $this->client->request('GET', '/register');

        // Récupérer le centre d'intérêt créé
        $ci = static::getContainer()->get('doctrine')->getRepository(CentreInteret::class)->findOneBy(['nom' => 'Sport']);

        $form = $crawler->selectButton('Register')->form([
            'registration_form[prenom]' => 'MonPseudoTest',
            'registration_form[email]' => 'test@example.com',
            'registration_form[dateNaissance]' => '2004-01-01',
            'registration_form[ville]' => 'Paris',
            'registration_form[genre]' => 'HOMME',
            'registration_form[plainPassword][first]' => 'password123',
            'registration_form[plainPassword][second]' => 'password123',
            'registration_form[centresInteret]' => [$ci->getId()],
        ]);

        $values = $form->getPhpValues();
        $values['registration_form']['latitude']  = 48.8566;
        $values['registration_form']['longitude'] = 2.3522;

        $this->client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        $this->assertResponseRedirects(); // Succès

        $user = static::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => 'test@example.com']);

        $this->assertNotNull($user);
        $this->assertEquals('MonPseudoTest', $user->getPrenom());
        $this->assertEquals(22, $user->getAge());
        $this->assertEquals('HOMME', $user->getGenre());
        $this->assertNotEquals('password123', $user->getPassword(), "Sécurité: le MDP est en clair !");
    }

    public function testRegistrationPageLoadsFrontendAssetsForDynamicValidation(): void
    {
        $this->client->request('GET', '/register');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();

        $this->assertStringContainsString('type="importmap"', $content);
        $this->assertStringContainsString('data-controller="registration-validation"', $content);
    }

    // ==========================================
    //          CAS INVALIDES (ERREURS)
    // ==========================================

    public function testPseudoPasRenseigne() {
        $this->submitInvalid(['registration_form[prenom]' => '']);
    }

    public function testMailPasRenseigne() {
        $this->submitInvalid(['registration_form[email]' => '']);
    }

    public function testMailInvalideFormat() {
        $this->submitInvalid(['registration_form[email]' => 'mauvais-format']);
    }

    public function testAgePasRenseigne() {
        $this->submitInvalid(['registration_form[dateNaissance]' => '']);
    }

    public function testAgeTropJeune() {
        $this->submitInvalid(['registration_form[dateNaissance]' => date('Y-m-d', strtotime('-10 years'))]);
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
    private function submitInvalid(array $overrides): void
    {
        $crawler = $this->client->request('GET', '/register');

        $defaultValues = [
            'registration_form[prenom]' => 'TestUser',
            'registration_form[email]' => 'error@test.com',
            'registration_form[dateNaissance]' => '2000-01-01',
            'registration_form[ville]' => 'Paris',
            'registration_form[genre]' => 'HOMME',
            'registration_form[plainPassword][first]' => 'password123',
            'registration_form[plainPassword][second]' => 'password123',
        ];

        $form = $crawler->selectButton('Register')->form();

        // On fusionne les valeurs par défaut avec les overrides
        $formData = array_merge($defaultValues, $overrides);

        foreach ($formData as $key => $value) {
            if ($form->has($key)) {
                $field = $form[$key];
                if (method_exists($field, 'disableValidation')) {
                    $field->disableValidation();
                }
                $field->setValue((string)$value);
            }
        }

        $this->client->submit($form, [
             'registration_form[latitude]' => 48.8566,
             'registration_form[longitude]' => 2.3522,
        ]);

        // On s'attend à ce que le serveur renvoie une erreur (422) et ne redirige pas
        $this->assertResponseStatusCodeSame(422);
    }
}
