<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Conversation;
use App\Entity\Message;
use App\Entity\Utilisateur;
use App\Repository\ConversationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Pusher\Pusher;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels complets pour la messagerie (ChatController).
 */
final class ChatControllerTest extends WebTestCase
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

        $pusherStub = $this->createStub(Pusher::class);
        $pusherStub->method('trigger')->willReturn(new \stdClass());
        $pusherStub->method('socket_auth')->willReturn('{"auth":"fake"}');

        static::getContainer()->set(Pusher::class, $pusherStub);
        $this->client->disableReboot();

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->updateSchema($metadata);

        $connection = $this->em->getConnection();
        $tables = ['message', 'conversation', 'utilisateur'];
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable $e) {}
        }

        $this->userAlice = $this->createTestUser('alice@test.com', 'Alice');
        $this->userBob = $this->createTestUser('bob@test.com', 'Bob');
        $this->userCharlie = $this->createTestUser('charlie@test.com', 'Charlie');
    }

    /**
     * TEST 1 : L'index de la messagerie s'affiche bien.
     */
    public function testIndexAfficheListeConversations(): void
    {
        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful("L'index de la messagerie (/chat) doit renvoyer une page HTTP 200.");
    }

    /**
     * TEST 2 : Accéder à une discussion précise.
     */
    public function testAccederAUnChatAutorise(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful("Alice devrait pouvoir accéder à la discussion avec Bob.");
    }

    /**
     * TEST 3 : L'accusé de lecture fonctionne automatiquement.
     */
    public function testMessageEstMarqueCommeLuALOuverture(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userBob, $this->userAlice, $this->em);

        $message = new Message($conversation, $this->userBob, 'Salut Alice, lis ça !');
        $this->em->persist($message);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->em->clear();
        $messageEnBase = $this->em->getRepository(Message::class)->find($message->getId());

        $this->assertTrue($messageEnBase->isLu(), "Le message de Bob doit passer en 'lu' quand Alice ouvre la discussion.");
    }

    /**
     * TEST 4 : L'envoi AJAX fonctionne et enregistre le message.
     */
    public function testEnvoyerMessageAjax(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $contenuMessage = 'Salut Bob, comment ça va ?';

        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => $contenuMessage])
        );

        $this->assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('ok', $response['status']);

        $messageEnBase = $this->em->getRepository(Message::class)->findOneBy(['contenu' => $contenuMessage]);
        $this->assertNotNull($messageEnBase, "Le message doit être enregistré en base de données.");
        $this->assertEquals($this->userAlice->getId(), $messageEnBase->getAuteur()->getId(), "L'auteur du message doit être Alice.");
    }

    /**
     * TEST 5 : Sécurité anti-message vide.
     */
    public function testRefusEnvoiMessageVide(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);

        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => '   '])
        );

        $this->assertResponseStatusCodeSame(400, "L'envoi d'un message vide doit renvoyer HTTP 400.");
    }

    /**
     * TEST 6 : Bloquer l'accès si l'utilisateur n'existe pas.
     */
    public function testErreurSiUtilisateurIntrouvable(): void
    {
        $this->client->loginUser($this->userAlice);

        $this->client->request('GET', '/chat/c/999999');
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/chat/c/999999/send', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['content' => 'Test']));
        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * TEST 7 : Sécurité Pusher (Un intrus ne peut pas s'abonner au chat des autres).
     */
    public function testPusherAuthRefuseUnIntrus(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userCharlie);

        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-conversation.' . $conversation->getId()
        ]);

        $this->assertResponseStatusCodeSame(403, "Charlie ne doit pas pouvoir s'abonner (Pusher) à la conversation d'Alice et Bob.");
    }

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
