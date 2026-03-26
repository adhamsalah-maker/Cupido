<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Conversation;
use App\Entity\Signalement;
use App\Entity\Utilisateur;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels pour le signalement d'une conversation.
 */
final class SignalementConversationTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    private Utilisateur $userAlice;
    private Utilisateur $userBob;
    private Utilisateur $userCharlie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
        $this->em = $this->client->getContainer()->get('doctrine')->getManager();

        // 1. Mise à jour automatique du schéma de la base de test
        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->updateSchema($metadata);

        // 2. Nettoyage complet
        $connection = $this->em->getConnection();
        $tables = ['signalement', 'message', 'conversation', 'utilisateur'];
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable $e) {}
        }

        // 3. Création des acteurs
        $this->userAlice = $this->createTestUser('alice@test.com', 'Alice');
        $this->userBob = $this->createTestUser('bob@test.com', 'Bob');
        $this->userCharlie = $this->createTestUser('charlie@test.com', 'Charlie'); // L'intrus
    }

    /**
     * TEST 1 : Un utilisateur signale une conversation valide.
     */
    public function testSignalerConversationAutorisee(): void
    {
        // On crée une conversation entre Alice et Bob
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);
        $conversationId = $conversation->getId();

        $this->client->loginUser($this->userAlice);

        // Alice signale la conversation avec une raison précise
        $raisonSignalement = "Propos injurieux";
        $this->client->request('POST', '/chat/c/' . $conversationId . '/signaler', [
            'raison' => $raisonSignalement
        ]);

        // Vérification 1 : Redirection vers l'index après succès
        $this->assertResponseRedirects('/chat');

        // Vérification 2 : Le signalement est bien en base de données
        $signalementEnBase = $this->em->getRepository(Signalement::class)->findOneBy([
            'idCible' => $conversationId,
            'typeCible' => Signalement::TYPE_CONVERSATION
        ]);

        $this->assertNotNull($signalementEnBase, "Le signalement doit être enregistré en base de données.");
        $this->assertEquals($raisonSignalement, $signalementEnBase->getRaison(), "La raison du signalement doit correspondre.");
        $this->assertEquals(Signalement::STATUT_EN_ATTENTE, $signalementEnBase->getStatut(), "Le statut par défaut doit être EN_ATTENTE.");
        $this->assertEquals(Signalement::STATUT_EN_ATTENTE, $signalementEnBase->getStatut(), "Le statut par défaut doit être EN_ATTENTE.");
    }

    /**
     * TEST 2 : Sécurité - Un intrus ne peut pas signaler une conversation qui n'est pas la sienne.
     */
    public function testRefusSignalementPourNonParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        // Charlie (qui n'est pas dans la conversation) tente de la signaler
        $this->client->loginUser($this->userCharlie);

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/signaler', [
            'raison' => "Je veux bannir Bob"
        ]);

        // Le contrôleur doit renvoyer une erreur 404 (createNotFoundException)
        $this->assertResponseStatusCodeSame(404, "Un utilisateur ne peut pas signaler une conversation à laquelle il n'appartient pas.");
    }

    /**
     * Utilitaire de création de compte pour le test.
     */
    private function createTestUser(string $email, string $prenom): Utilisateur
    {
        $user = new Utilisateur();
        $user->setEmail($email)
            ->setPrenom($prenom)
            ->setMotDePasse('motdepasse')
            ->setDateNaissance(new \DateTimeImmutable('1995-01-01'))
            ->setStatutCompte(Utilisateur::STATUT_ACTIF)
            ->setRoleMetier(Utilisateur::ROLE_UTILISATEUR);

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
