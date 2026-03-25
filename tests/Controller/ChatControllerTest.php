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

    private function csrfFromConversationPage(int $conversationId, string $actionPath): string
    {
        $crawler = $this->client->request('GET', '/chat/c/' . $conversationId);
        $this->assertResponseIsSuccessful();

        $selector = sprintf('form[action="%s"] input[name="_token"]', $actionPath);
        $node = $crawler->filter($selector);

        if ($node->count() === 0) {
            $selectorAbs = sprintf('form[action$="%s"] input[name="_token"]', $actionPath);
            $node = $crawler->filter($selectorAbs);
        }

        if ($node->count() === 0) {
            $this->fail(sprintf('Token CSRF introuvable pour action="%s"', $actionPath));
        }

        $token = (string) $node->first()->attr('value');
        $this->assertNotSame('', $token);

        return $token;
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

    /**
     * TEST 8 : Un participant peut s'authentifier sur le canal Pusher.
     */
    public function testPusherAuthAccepteUnParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);

        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-conversation.' . $conversation->getId()
        ]);

        $this->assertResponseIsSuccessful("Alice doit pouvoir s'authentifier sur le canal Pusher de sa conversation.");
    }

    /**
     * TEST 9 : Pusher auth refuse si socket_id ou channel_name manquant.
     */
    public function testPusherAuthRefuseSansParametres(): void
    {
        $this->client->loginUser($this->userAlice);

        // Sans socket_id
        $this->client->request('POST', '/chat/pusher/auth', [
            'channel_name' => 'private-conversation.1'
        ]);
        $this->assertResponseStatusCodeSame(403, "Pusher auth doit refuser sans socket_id.");

        // Sans channel_name
        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678'
        ]);
        $this->assertResponseStatusCodeSame(403, "Pusher auth doit refuser sans channel_name.");

        // Sans aucun paramètre
        $this->client->request('POST', '/chat/pusher/auth');
        $this->assertResponseStatusCodeSame(403, "Pusher auth doit refuser sans aucun paramètre.");
    }

    /**
     * TEST 10 : Pusher auth refuse un channel_name invalide.
     */
    public function testPusherAuthRefuseChannelInvalide(): void
    {
        $this->client->loginUser($this->userAlice);

        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'invalid-channel-name'
        ]);
        $this->assertResponseStatusCodeSame(403, "Pusher auth doit refuser un channel_name invalide.");
    }

    /**
     * TEST 11 : Un non-participant ne peut pas accéder à la discussion.
     */
    public function testAccesRefuseSiNonParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userCharlie);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseStatusCodeSame(404, "Charlie ne doit pas pouvoir accéder à la discussion entre Alice et Bob.");
    }

    /**
     * TEST 12 : Un non-participant ne peut pas envoyer de message.
     */
    public function testEnvoiRefuseSiNonParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userCharlie);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Intrusion !'])
        );

        $this->assertResponseStatusCodeSame(404, "Charlie ne doit pas pouvoir envoyer un message dans la conversation d'Alice et Bob.");
    }

    /**
     * TEST 13 : Bloquer une conversation redirige vers l'index.
     */
    public function testBloquerConversationRedirigeVersIndex(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $csrfToken = $this->csrfFromConversationPage(
            $conversation->getId(),
            '/chat/c/' . $conversation->getId() . '/bloquer'
        );

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/chat', null, "Bloquer doit rediriger vers l'index du chat.");
    }

    /**
     * TEST 14 : Signaler une conversation redirige vers l'index.
     */
    public function testSignalerConversationRedirigeVersIndex(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/signaler');

        $this->assertResponseRedirects('/chat', null, "Signaler doit rediriger vers l'index du chat.");
    }

    /**
     * TEST 15 : L'envoi dans une conversation bloquée est refusé (HTTP 403).
     */
    public function testEnvoiRefuseSiConversationBloquee(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        // Bloquer la conversation
        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userBob);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Ce message ne doit pas passer'])
        );

        $this->assertResponseStatusCodeSame(403, "L'envoi dans une conversation bloquée doit renvoyer HTTP 403.");
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('Conversation bloquée.', $response['error']);
    }

    /**
     * TEST 16 : L'accès au chat nécessite une authentification.
     */
    public function testAccesChatRequiertAuthentification(): void
    {
        $this->client->request('GET', '/chat');
        $this->assertResponseRedirects('/signin', null, "Un utilisateur non connecté doit être redirigé vers la page de connexion.");
    }

    /**
     * TEST 17 : Envoi d'un JSON sans champ 'content'.
     */
    public function testEnvoiSansChampContent(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['foo' => 'bar'])
        );

        $this->assertResponseStatusCodeSame(400, "L'envoi sans champ 'content' doit renvoyer HTTP 400.");
    }

    /**
     * TEST 18 : L'utilisateur 2 (Bob) peut aussi accéder à la discussion.
     */
    public function testAccesAuChatParLAutreParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userBob);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful("Bob devrait pouvoir accéder à la discussion avec Alice.");
    }

    /**
     * TEST 19 : L'index affiche les conversations de l'utilisateur.
     */
    public function testIndexAfficheConversationsAvecMessages(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $message = new Message($conversation, $this->userBob, 'Salut Alice !');
        $this->em->persist($message);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Bob');
    }

    /**
     * TEST 20 : Envoi de message met à jour la conversation (vérifie que le message est visible).
     */
    public function testMessageEnvoyeEstVisibleDansLaConversation(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $message = new Message($conversation, $this->userAlice, 'Message test visibilité');
        $this->em->persist($message);
        $this->em->flush();

        $this->client->loginUser($this->userBob);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Message test visibilité');
    }

    /**
     * TEST 21 : Vérifier que show() renvoie bien le 'other' (l'autre participant).
     */
    public function testShowRenvoieLAutreParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        // Alice ouvre la conversation → other = Bob
        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Bob');

        // Bob ouvre la conversation → other = Alice
        $this->client->loginUser($this->userBob);
        $crawler = $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Alice');
    }

    /**
     * TEST 22 : Les messages de l'expéditeur ne sont pas marqués comme lus.
     */
    public function testMessagesExpedieurNonMarquesCommelus(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $message = new Message($conversation, $this->userAlice, 'Mon propre message');
        $this->em->persist($message);
        $this->em->flush();
        $messageId = $message->getId();

        // Alice ouvre sa propre conversation — ses messages ne doivent PAS passer en lu
        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->em->clear();
        $reloaded = $this->em->getRepository(Message::class)->find($messageId);
        $this->assertFalse($reloaded->isLu(), "Les messages envoyés par l'utilisateur ne doivent pas être marqués comme lus par markAsRead.");
    }

    // ========================================================================
    //  TESTS BLOCAGE / DÉBLOCAGE DE CONVERSATION
    // ========================================================================

    /**
     * TEST 23 : Bloquer une conversation la marque comme bloquée en base.
     */
    public function testBloquerConversationMarqueeEnBase(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $csrfToken = $this->csrfFromConversationPage(
            $conversation->getId(),
            '/chat/c/' . $conversation->getId() . '/bloquer'
        );

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/chat');

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertTrue($reloaded->isBloquee(), "La conversation doit être marquée comme bloquée.");
        $this->assertSame($this->userAlice->getId(), $reloaded->getBloqueur()->getId(), "Le bloqueur doit être Alice.");
    }

    /**
     * TEST 24 : Après blocage, ni le bloqueur ni le bloqué ne peuvent envoyer de message.
     */
    public function testAucunMessageApresBlockage(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        // Alice (bloqueur) ne peut pas envoyer
        $this->client->loginUser($this->userAlice);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Message du bloqueur'])
        );
        $this->assertResponseStatusCodeSame(403, "Le bloqueur ne doit pas pouvoir envoyer de message.");

        // Bob (bloqué) ne peut pas envoyer
        $this->client->loginUser($this->userBob);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Message du bloqué'])
        );
        $this->assertResponseStatusCodeSame(403, "Le bloqué ne doit pas pouvoir envoyer de message.");
    }

    /**
     * TEST 25 : La conversation bloquée reste accessible en lecture (show).
     */
    public function testConversationBloqueeLisible(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $message = new Message($conversation, $this->userBob, 'Message avant blocage');
        $this->em->persist($message);
        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        // Alice peut toujours voir la conversation
        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Message avant blocage');
        $this->assertSelectorTextContains('body', 'bloquée');

        // Bob aussi peut toujours voir la conversation
        $this->client->loginUser($this->userBob);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Message avant blocage');
    }

    /**
     * TEST 26 : Le bloqueur peut débloquer la conversation.
     */
    public function testBloqueurPeutDebloquer(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $csrfToken = $crawler->filter('form[action*="debloquer"] input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/chat/c/' . $conversation->getId());

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertFalse($reloaded->isBloquee(), "La conversation doit être débloquée.");
        $this->assertNull($reloaded->getBloqueur(), "Le bloqueur doit être null après déblocage.");
    }

    /**
     * TEST 27 : Le bloqué ne peut PAS débloquer la conversation.
     */
    public function testBloquéNePeutPasDebloquer(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $csrfToken = $this->csrfFromConversationPage(
            $conversation->getId(),
            '/chat/c/' . $conversation->getId() . '/debloquer'
        );

        $this->client->loginUser($this->userBob);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', [
            '_token' => $csrfToken,
        ]);

        // Redirige vers index avec erreur (Bob n'est pas le bloqueur)
        $this->assertResponseRedirects('/chat');

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertTrue($reloaded->isBloquee(), "La conversation doit rester bloquée (Bob n'est pas le bloqueur).");
    }

    /**
     * TEST 28 : Après déblocage, les messages peuvent à nouveau être envoyés.
     */
    public function testEnvoiPossibleApresDeblocage(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        // Bloquer puis débloquer
        $conversation->bloquer($this->userAlice);
        $this->em->flush();
        $conversation->debloquer();
        $this->em->flush();

        // Bob peut maintenant envoyer un message
        $this->client->loginUser($this->userBob);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Message après déblocage'])
        );

        $this->assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('ok', $response['status']);
    }

    /**
     * TEST 29 : Un non-participant ne peut pas bloquer la conversation.
     */
    public function testNonParticipantNePeutPasBloquer(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userCharlie);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', [
            '_token' => 'any_token',
        ]);

        $this->assertResponseStatusCodeSame(404, "Charlie ne doit pas pouvoir bloquer la conversation d'Alice et Bob.");
    }

    /**
     * TEST 30 : Un non-participant ne peut pas débloquer la conversation.
     */
    public function testNonParticipantNePeutPasDebloquer(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userCharlie);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', [
            '_token' => 'any_token',
        ]);

        $this->assertResponseStatusCodeSame(404, "Charlie ne doit pas pouvoir débloquer la conversation d'Alice et Bob.");
    }

    /**
     * TEST 31 : Le token CSRF invalide est refusé pour le blocage.
     */
    public function testBloquerAvecCsrfInvalide(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', [
            '_token' => 'invalid_token',
        ]);

        $this->assertResponseStatusCodeSame(403, "Un token CSRF invalide doit être refusé.");
    }

    /**
     * TEST 32 : L'affichage dans la sidebar indique la conversation bloquée.
     */
    public function testSidebarAfficheIndicateurBloquee(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Bloquée');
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
    public function testHistoriqueMessagesComplet(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        // Ajouter plusieurs messages
        $m1 = new Message($conversation, $this->userAlice, 'Message 1');
        $m2 = new Message($conversation, $this->userBob, 'Message 2');
        $m3 = new Message($conversation, $this->userAlice, 'Message 3');

        $this->em->persist($m1);
        $this->em->persist($m2);
        $this->em->persist($m3);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful();

        // Vérifier que tous les messages sont visibles
        $this->assertSelectorTextContains('body', 'Message 1');
        $this->assertSelectorTextContains('body', 'Message 2');
        $this->assertSelectorTextContains('body', 'Message 3');
    }

    public function testOrdreMessages(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $m1 = new Message($conversation, $this->userAlice, 'Premier');
        sleep(1);
        $m2 = new Message($conversation, $this->userBob, 'Deuxieme');

        $this->em->persist($m1);
        $this->em->persist($m2);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful();

        $content = $this->client->getResponse()->getContent();

        $this->assertTrue(
            strpos($content, 'Premier') < strpos($content, 'Deuxieme'),
            "Les messages doivent être affichés dans l'ordre chronologique"
        );
    }
    public function testConversationExisteApresMatch(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);

        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->assertNotNull($conversation);
        $this->assertEquals($this->userAlice->getId(), $conversation->getUtilisateur1()->getId());
    }

    public function testUtilisateurNeVoitQueSesConversations(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);

        // Alice <-> Bob
        $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        // Bob <-> Charlie
        $convRepo->findOrCreate($this->userBob, $this->userCharlie, $this->em);

        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful();

        // Alice voit Bob
        $this->assertSelectorTextContains('body', 'Bob');

        // Alice ne doit PAS voir Charlie
        $this->assertSelectorTextNotContains('body', 'Charlie');
    }

}
