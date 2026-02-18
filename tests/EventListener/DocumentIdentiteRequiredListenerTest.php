<?php

namespace App\Tests\EventListener;

use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class DocumentIdentiteRequiredListenerTest extends WebTestCase
{
    private ?EntityManagerInterface $entityManager = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entityManager = null;
    }

    private function initializeDatabase($client): void
    {
        $this->entityManager = $client->getContainer()->get('doctrine')->getManager();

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

    /**
     * Test que les utilisateurs EN_ATTENTE_DOC authentifiés sont redirigés vers /register/identity
     */
    public function testAuthenticatedUserWithEnAttentDocStatusIsRedirected(): void
    {
        $client = static::createClient();
        $this->initializeDatabase($client);

        // Créer un utilisateur EN_ATTENTE_DOC
        $user = new Utilisateur();
        $user->setPrenom('testuser');
        $user->setEmail('test@example.com');
        $user->setMotDePasse('hashedpassword');
        $user->setDateNaissance(new \DateTimeImmutable('-25 years'));
        $user->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_DOC);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Authentifier l'utilisateur
        $client->loginUser($user);

        // Essayer d'accéder au dashboard
        $client->request('GET', '/discover');

        // Devrait être redirigé vers /register/identity
        $this->assertResponseRedirects('/register/identity');
    }

    /**
     * Test que les utilisateurs EN_ATTENTE_DOC authentifiés PEUVENT accéder à /register/identity
     */
    public function testAuthenticatedUserWithEnAttentDocStatusCanAccessDocumentPage(): void
    {
        $client = static::createClient();
        $this->initializeDatabase($client);

        // Créer un utilisateur EN_ATTENTE_DOC
        $user = new Utilisateur();
        $user->setPrenom('testuser');
        $user->setEmail('test@example.com');
        $user->setMotDePasse('hashedpassword');
        $user->setDateNaissance(new \DateTimeImmutable('-25 years'));
        $user->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_DOC);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Authentifier l'utilisateur
        $client->loginUser($user);

        // Accéder à la page de transmission du document
        $client->request('GET', '/register/identity');

        // Ne devrait PAS être redirigé
        $this->assertResponseIsSuccessful();
    }

    /**
     * Test que les utilisateurs ACTIF authentifiés peuvent accéder à /discover
     */
    public function testAuthenticatedActiveUserCanAccessDashboard(): void
    {
        $client = static::createClient();
        $this->initializeDatabase($client);

        // Créer un utilisateur ACTIF
        $user = new Utilisateur();
        $user->setPrenom('testuser');
        $user->setEmail('test@example.com');
        $user->setMotDePasse('hashedpassword');
        $user->setDateNaissance(new \DateTimeImmutable('-25 years'));
        $user->setStatutCompte(Utilisateur::STATUT_ACTIF);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Authentifier l'utilisateur
        $client->loginUser($user);

        // Accéder au dashboard
        $client->request('GET', '/discover');

        // Ne devrait PAS être redirigé (statut 200 ou 404 si la page n'existe pas, mais pas 302)
        $this->assertFalse($client->getResponse()->isRedirect());
    }
}

