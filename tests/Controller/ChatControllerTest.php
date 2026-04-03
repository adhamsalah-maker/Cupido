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

    /**
     * PRÉPARATION (setUp)
     * Scénario : S'exécute automatiquement avant chaque test.
     * Vérification : On s'assure que la base de données est vide, que les tables sont à jour,
     * et on crée 3 utilisateurs de test (Alice, Bob, Charlie) pour avoir un environnement sain.
     */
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
     * OUTIL INTERNE
     * Sert à récupérer le jeton de sécurité (CSRF) caché dans le code HTML de la page de conversation,
     * indispensable pour tester les actions de type POST (comme bloquer ou débloquer).
     */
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
     * TEST 1 : Affichage de l'index.
     * Scénario : Alice se connecte et va sur la page principale de la messagerie (/chat).
     * Vérification : La page charge correctement sans planter (HTTP 200).
     */
    public function testIndexAfficheListeConversations(): void
    {
        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful("L'index de la messagerie (/chat) doit renvoyer une page HTTP 200.");
    }

    /**
     * TEST 2 : Accès à une discussion.
     * Scénario : Alice clique sur sa conversation avec Bob.
     * Vérification : Le serveur autorise l'accès et charge la page (HTTP 200).
     */
    public function testAccederAUnChatAutorise(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful("Alice devrait pouvoir accéder à la discussion avec Bob.");
    }

    public function testChatAfficheUnLienVersLeProfilPublicDeLAutreUtilisateur(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('/profil/' . $this->userBob->getId(), $content);
        $this->assertStringContainsString('Bob', $content);
    }

    /**
     * TEST 3 : Accusé de lecture.
     * Scénario : Un message non lu est en attente pour Alice. Alice ouvre la discussion.
     * Vérification : Le système doit automatiquement chercher ce message en base de données et changer son statut `lu` à `true`.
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
     * TEST 4 : Envoi de message.
     * Scénario : Alice envoie un payload JSON contenant le texte de son message.
     * Vérification : Le serveur valide l'envoi, et le test va vérifier directement dans PostgreSQL que la ligne a bien été insérée avec le bon texte et le bon auteur.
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
     * TEST 5 : Message vide interdit.
     * Scénario : Alice tente d'envoyer un message contenant uniquement des espaces.
     * Vérification : Le serveur refuse la requête pour éviter le spam (HTTP 400 Bad Request).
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
     * TEST 6 : Conversation inexistante.
     * Scénario : Alice tape à la main l'ID "999999" dans l'URL.
     * Vérification : L'application ne plante pas, elle renvoie proprement une erreur "Introuvable" (HTTP 404).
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
     * TEST 7 : Sécurité Websockets (Cas de l'espion).
     * Scénario : Charlie demande à Pusher de l'abonner au canal de chat privé d'Alice et Bob.
     * Vérification : Le serveur réalise que Charlie n'est pas dans cette conversation et bloque l'accès (HTTP 403 Forbidden).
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
     * TEST 8 : Sécurité Websockets (Cas légitime).
     * Scénario : Alice demande à Pusher de s'abonner à son propre canal de chat avec Bob.
     * Vérification : Le serveur vérifie qu'elle est bien participante et l'autorise (HTTP 200).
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
     * TEST 9 : Sécurité Websockets (Requêtes malformées).
     * Scénario : Un script malveillant tente de s'authentifier sur Pusher en omettant des paramètres obligatoires.
     * Vérification : Ton code rejette ces requêtes incomplètes (HTTP 403).
     */
    public function testPusherAuthRefuseSansParametres(): void
    {
        $this->client->loginUser($this->userAlice);

        $this->client->request('POST', '/chat/pusher/auth', ['channel_name' => 'private-conversation.1']);
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/chat/pusher/auth', ['socket_id' => '1234.5678']);
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/chat/pusher/auth');
        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * TEST 10 : Sécurité Websockets (Mauvais format).
     * Scénario : Quelqu'un essaie de s'abonner à un nom de canal qui ne respecte pas le format "private-conversation.ID".
     * Vérification : Rejet immédiat (HTTP 403).
     */
    public function testPusherAuthRefuseChannelInvalide(): void
    {
        $this->client->loginUser($this->userAlice);

        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'invalid-channel-name'
        ]);
        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * TEST 11 : Protection en lecture.
     * Scénario : Charlie essaie d'ouvrir la page web de la discussion d'Alice et Bob.
     * Vérification : Accès refusé (HTTP 404, pour ne pas confirmer à Charlie que la conversation existe).
     */
    public function testAccesRefuseSiNonParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userCharlie);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * TEST 12 : Protection en écriture.
     * Scénario : Charlie tente de forcer l'envoi d'un message API dans la discussion d'Alice et Bob.
     * Vérification : Ton backend bloque l'envoi (HTTP 404).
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

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * TEST 13 : Comportement UI après blocage.
     * Scénario : Alice bloque la conversation.
     * Vérification : L'application la redirige hors de la discussion bloquée, vers l'accueil des messages.
     */
    public function testBloquerConversationRedirigeVersIndex(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $csrfToken = $this->csrfFromConversationPage($conversation->getId(), '/chat/c/' . $conversation->getId() . '/bloquer');

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', ['_token' => $csrfToken]);

        $this->assertResponseRedirects('/chat');
    }

    /**
     * TEST 14 : Comportement UI après signalement.
     * Scénario : Alice signale la conversation.
     * Vérification : L'application traite la demande et la redirige vers l'accueil.
     */
    public function testSignalerConversationRedirigeVersIndex(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/signaler');

        $this->assertResponseRedirects('/chat');
    }

    /**
     * TEST 15 : Envoi interdit si bloqué.
     * Scénario : La conversation est bloquée. Bob essaie quand même d'envoyer un message via l'API.
     * Vérification : Le serveur lui renvoie une erreur 403 avec un message explicite.
     */
    public function testEnvoiRefuseSiConversationBloquee(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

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

        $this->assertResponseStatusCodeSame(403);
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('Conversation bloquée.', $response['error']);
    }

    /**
     * TEST 16 : Protection globale.
     * Scénario : Un visiteur anonyme (non connecté) essaie d'aller sur /chat.
     * Vérification : Le pare-feu Symfony intervient et le renvoie sur la page de connexion.
     */
    public function testAccesChatRequiertAuthentification(): void
    {
        $this->client->request('GET', '/chat');
        $this->assertResponseRedirects('/signin');
    }

    /**
     * TEST 17 : API Robuste.
     * Scénario : Le Javascript envoie un JSON malformé qui ne contient pas la clé "content".
     * Vérification : Le backend gère l'erreur proprement (HTTP 400).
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

        $this->assertResponseStatusCodeSame(400);
    }

    /**
     * TEST 18 : Symétrie de l'accès.
     * Scénario : Bob tente d'accéder à la conversation initiée par Alice.
     * Vérification : L'accès est bien bilatéral, il est autorisé.
     */
    public function testAccesAuChatParLAutreParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userBob);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful();
    }

    /**
     * TEST 19 : UI Liste des contacts.
     * Scénario : Alice va sur la page /chat. Une conversation existe avec Bob.
     * Vérification : Le prénom de Bob doit s'afficher quelque part dans le code HTML de la page (barre latérale).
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
     * TEST 20 : UI Affichage des messages.
     * Scénario : Bob ouvre la discussion.
     * Vérification : Le texte du message d'Alice est bien présent dans le HTML renvoyé par Twig.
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
     * TEST 21 : Logique d'interlocuteur (variable "other" dans Twig).
     * Scénario : On s'assure que le système identifie bien qui parle à qui.
     * Vérification : Si Alice ouvre, l'interlocuteur affiché est Bob. Si Bob ouvre, c'est Alice.
     */
    public function testShowRenvoieLAutreParticipant(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertSelectorTextContains('body', 'Bob');

        $this->client->loginUser($this->userBob);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertSelectorTextContains('body', 'Alice');
    }

    /**
     * TEST 22 : Logique d'accusé de lecture (anti-bug).
     * Scénario : Alice s'envoie un message et ouvre la page.
     * Vérification : Ton code ne doit pas marquer "lu" les propres messages d'Alice (seuls ceux de Bob doivent l'être).
     */
    public function testMessagesExpedieurNonMarquesCommelus(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $message = new Message($conversation, $this->userAlice, 'Mon propre message');
        $this->em->persist($message);
        $this->em->flush();
        $messageId = $message->getId();

        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->em->clear();
        $reloaded = $this->em->getRepository(Message::class)->find($messageId);
        $this->assertFalse($reloaded->isLu(), "Les propres messages de l'utilisateur restent non-lus jusqu'à ce que l'AUTRE les ouvre.");
    }

    /**
     * TEST 23 : Effet du blocage en base de données.
     * Scénario : Alice soumet le formulaire pour bloquer Bob.
     * Vérification : La base de données est mise à jour : le flag `est_bloquee` passe à true, et l'ID du bloqueur (Alice) y est inscrit.
     */
    public function testBloquerConversationMarqueeEnBase(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $csrfToken = $this->csrfFromConversationPage($conversation->getId(), '/chat/c/' . $conversation->getId() . '/bloquer');

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', ['_token' => $csrfToken]);

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertTrue($reloaded->isBloquee());
        $this->assertSame($this->userAlice->getId(), $reloaded->getBloqueur()->getId());
    }

    /**
     * TEST 24 : Double verrouillage en écriture après blocage.
     * Scénario : La conversation est bloquée. Alice et Bob essaient tous les deux d'envoyer un message.
     * Vérification : Le code empêche le bloqueur ET le bloqué d'écrire (HTTP 403 dans les deux cas).
     */
    public function testAucunMessageApresBlockage(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/send', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['content' => 'Texte']));
        $this->assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->userBob);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/send', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['content' => 'Texte']));
        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * TEST 25 : Historique lisible après blocage.
     * Scénario : La conversation est bloquée.
     * Vérification : L'action de blocage n'efface pas les messages. Alice et Bob peuvent toujours charger l'historique de la page (HTTP 200).
     */
    public function testConversationBloqueeLisible(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $message = new Message($conversation, $this->userBob, 'Message historique');
        $this->em->persist($message);
        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Message historique');

        $this->client->loginUser($this->userBob);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
    }

    /**
     * TEST 26 : Droits de déblocage (Le propriétaire).
     * Scénario : Alice a bloqué la conversation, elle décide de la débloquer.
     * Vérification : L'action est autorisée. La base de données efface l'état de blocage.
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

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', ['_token' => $csrfToken]);

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertFalse($reloaded->isBloquee());
    }

    /**
     * TEST 27 : Droits de déblocage (La cible).
     * Scénario : Bob est la personne qui a été bloquée. Il essaie de soumettre la requête pour se débloquer lui-même.
     * Vérification : Ton backend vérifie que Bob n'est pas le "bloqueur", il l'empêche de faire l'action.
     */
    public function testBloquéNePeutPasDebloquer(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $csrfToken = $this->csrfFromConversationPage($conversation->getId(), '/chat/c/' . $conversation->getId() . '/debloquer');

        $this->client->loginUser($this->userBob);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', ['_token' => $csrfToken]);

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertTrue($reloaded->isBloquee(), "La base de données doit toujours avoir le statut bloqué.");
    }

    /**
     * TEST 28 : Rétablissement de la messagerie.
     * Scénario : Après un blocage puis un déblocage.
     * Vérification : L'envoi de nouveaux messages fonctionne à nouveau normalement (Code 200, statut ok).
     */
    public function testEnvoiPossibleApresDeblocage(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();
        $conversation->debloquer();
        $this->em->flush();

        $this->client->loginUser($this->userBob);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/send', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['content' => 'Message !']));

        $this->assertResponseIsSuccessful();
    }

    /**
     * TEST 29 : Blocage par un tiers.
     * Scénario : Charlie essaie d'envoyer la commande pour bloquer la conversation d'Alice.
     * Vérification : L'action est impossible (HTTP 404).
     */
    public function testNonParticipantNePeutPasBloquer(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userCharlie);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', ['_token' => 'any_token']);

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * TEST 30 : Déblocage par un tiers.
     * Scénario : Charlie essaie de débloquer la conversation d'Alice.
     * Vérification : L'action est impossible (HTTP 404).
     */
    public function testNonParticipantNePeutPasDebloquer(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userCharlie);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', ['_token' => 'any_token']);

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * TEST 31 : Sécurité Anti-Falsification (CSRF).
     * Scénario : Un site externe essaie de forcer Alice à bloquer Bob sans qu'elle le veuille (en n'ayant pas le bon jeton de sécurité caché).
     * Vérification : Le formulaire est rejeté (HTTP 403 Forbidden).
     */
    public function testBloquerAvecCsrfInvalide(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $this->client->loginUser($this->userAlice);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', ['_token' => 'invalid_token']);

        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * TEST 32 : UI Indicateur de blocage.
     * Scénario : Alice regarde sa liste de messages sur la gauche. L'une des discussions est bloquée.
     * Vérification : Le mot "Bloquée" doit apparaître dans le code HTML pour informer visuellement l'utilisateur.
     */
    public function testSidebarAfficheIndicateurBloquee(): void
    {
        $convRepo = static::getContainer()->get(ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($this->userAlice, $this->userBob, $this->em);

        $conversation->bloquer($this->userAlice);
        $this->em->flush();

        $this->client->loginUser($this->userAlice);
        $crawler = $this->client->request('GET', '/chat');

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
}
