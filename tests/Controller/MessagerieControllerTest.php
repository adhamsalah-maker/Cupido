<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Conversation;
use App\Entity\Message;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Pusher\Pusher;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MessagerieControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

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

        // Met a jour le schema
        $schemaTool->updateSchema($metadata);

        // Nettoyage des donnees
        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable $e) {
                try {
                    $connection->executeStatement("DELETE FROM \"$table\"");
                } catch (\Throwable $innerE) {
                }
            }
        }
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

    private function createConversation(Utilisateur $u1, Utilisateur $u2): Conversation
    {
        if ($u1->getId() > $u2->getId()) {
            $tmp = $u1;
            $u1 = $u2;
            $u2 = $tmp;
        }

        $conversation = new Conversation($u1, $u2);
        $this->em->persist($conversation);
        $this->em->flush();

        return $conversation;
    }

    private function createMessage(Conversation $conversation, Utilisateur $auteur, string $contenu, bool $lu = false): Message
    {
        $message = new Message($conversation, $auteur, $contenu);
        if ($lu) {
            $message->marquerCommeLu();
        }

        $this->em->persist($message);
        $this->em->flush();

        return $message;
    }

    // Cas 1: acces authentifie requis
    public function testChatRequiresAuthentication(): void
    {
        $this->client->request('GET', '/chat');
        $this->assertResponseRedirects('/signin');
    }

    // Cas 2: n'affiche que les conversations du user connecte
    public function testIndexShowsOnlyCurrentUserConversations(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-chat@example.com', 'prenom' => 'Moi', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u2 = $this->createTestUser($this->em, ['email' => 'alice-chat@example.com', 'prenom' => 'Alice', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u3 = $this->createTestUser($this->em, ['email' => 'bob-chat@example.com', 'prenom' => 'Bob', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u4 = $this->createTestUser($this->em, ['email' => 'charlie-chat@example.com', 'prenom' => 'Charlie', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conv1 = $this->createConversation($me, $u2);
        $this->createMessage($conv1, $u2, 'Salut Moi');

        $conv2 = $this->createConversation($me, $u3);
        $this->createMessage($conv2, $me, 'Salut Bob');

        $convOther = $this->createConversation($u2, $u4);
        $this->createMessage($convOther, $u2, 'Hors scope');

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Alice');
        $this->assertSelectorTextContains('body', 'Bob');
        $this->assertSelectorTextNotContains('body', 'Charlie');
    }


    // Cas 3: un message non lu recu est marque comme lu apres ouverture de la conversation
    public function testOpeningConversationMarksUnreadMessagesAsRead(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-read@example.com', 'prenom' => 'MeRead', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-read@example.com', 'prenom' => 'Nina', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $message = $this->createMessage($conversation, $other, 'Message non lu', false);
        $messageId = $message->getId();

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();

        $this->em->clear();
        $reloaded = $this->em->getRepository(Message::class)->find($messageId);
        $this->assertNotNull($reloaded);
        $this->assertTrue($reloaded->isLu());
    }

    // Cas 4: utilisateur sans conversation
    public function testIndexWithNoConversationShowsEmptyState(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'solo-chat@example.com', 'prenom' => 'Solo', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucune discussion');
    }

    // Cas 5: les messages envoyes par moi ne doivent pas compter en non-lu
    public function testUnreadIndicatorIgnoresMessagesSentByCurrentUser(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-unread-self@example.com', 'prenom' => 'MeSelf', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-unread-self@example.com', 'prenom' => 'Lia', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $myUnreadLikeMessage = $this->createMessage($conversation, $me, 'Message envoye par moi', false);

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat');
        $this->assertResponseIsSuccessful();

        // Les messages non lus envoyes par l'utilisateur connecte ne comptent pas.
        $this->em->clear();
        $reloaded = $this->em->getRepository(Message::class)->find($myUnreadLikeMessage->getId());
        $this->assertNotNull($reloaded);
        $this->assertFalse($reloaded->isLu());
        $this->assertSelectorTextNotContains('body', '1 non lu');
    }

    // Cas 6: compteur exact des non-lus (ignore les messages envoyes par moi)
    public function testUnreadCounterMatchesExactUnreadMessagesFromOtherUser(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-unread-count@example.com', 'prenom' => 'MeCount', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-unread-count@example.com', 'prenom' => 'Noa', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        // 2 messages non lus recus
        $this->createMessage($conversation, $other, 'Non lu 1', false);
        $this->createMessage($conversation, $other, 'Non lu 2', false);
        // 1 message deja lu recu
        $this->createMessage($conversation, $other, 'Deja lu', true);
        // 1 message envoye par moi (ne doit pas compter)
        $this->createMessage($conversation, $me, 'Message de moi', false);

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat');
        $this->assertResponseIsSuccessful();

        $count = $this->em->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(Message::class, 'm')
            ->where('m.conversation = :conversation')
            ->andWhere('m.auteur != :me')
            ->andWhere('m.lu = false')
            ->setParameter('conversation', $conversation)
            ->setParameter('me', $me)
            ->getQuery()
            ->getSingleScalarResult();

        $this->assertSame(2, (int) $count);
    }

    // Cas 7: compteur non-lu remet a 0 apres ouverture (marquage comme lu)
    public function testUnreadCounterResetsToZeroAfterOpeningConversation(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-unread-reset@example.com', 'prenom' => 'MeReset', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-unread-reset@example.com', 'prenom' => 'Tao', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $this->createMessage($conversation, $other, 'Avant ouverture 1', false);
        $this->createMessage($conversation, $other, 'Avant ouverture 2', false);

        $this->client->loginUser($me);

        // Avant ouverture: 2 non-lus attendus
        $this->client->request('GET', '/chat');
        $this->assertResponseIsSuccessful();

        $beforeCount = $this->em->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(Message::class, 'm')
            ->where('m.conversation = :conversation')
            ->andWhere('m.auteur != :me')
            ->andWhere('m.lu = false')
            ->setParameter('conversation', $conversation)
            ->setParameter('me', $me)
            ->getQuery()
            ->getSingleScalarResult();

        $this->assertSame(2, (int) $beforeCount);

        // Ouverture de la conversation -> marquage comme lu
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();

        $this->em->clear();
        $conversationReloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $meReloaded = $this->em->getRepository(Utilisateur::class)->find($me->getId());

        $afterCount = $this->em->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(Message::class, 'm')
            ->where('m.conversation = :conversation')
            ->andWhere('m.auteur != :me')
            ->andWhere('m.lu = false')
            ->setParameter('conversation', $conversationReloaded)
            ->setParameter('me', $meReloaded)
            ->getQuery()
            ->getSingleScalarResult();

        $this->assertSame(0, (int) $afterCount);
    }

    // Cas 8: un non-participant ne peut pas acceder a la conversation
    public function testNonParticipantCannotAccessConversation(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'part1@example.com', 'prenom' => 'Part1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u2 = $this->createTestUser($this->em, ['email' => 'part2@example.com', 'prenom' => 'Part2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $intrus = $this->createTestUser($this->em, ['email' => 'intrus@example.com', 'prenom' => 'Intrus', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($u1, $u2);

        $this->client->loginUser($intrus);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseStatusCodeSame(404);
    }

    // Cas 9: envoi de message AJAX fonctionne
    public function testSendMessageAjax(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-send@example.com', 'prenom' => 'Sender', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-send@example.com', 'prenom' => 'Receiver', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Bonjour depuis le test !'])
        );

        $this->assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('ok', $response['status']);

        $msg = $this->em->getRepository(Message::class)->findOneBy(['contenu' => 'Bonjour depuis le test !']);
        $this->assertNotNull($msg);
        $this->assertSame($me->getId(), $msg->getAuteur()->getId());
    }

    // Cas 10: refus d'envoi de message vide
    public function testSendEmptyMessageIsRejected(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-empty@example.com', 'prenom' => 'MeEmpty', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-empty@example.com', 'prenom' => 'OtherEmpty', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => '   '])
        );

        $this->assertResponseStatusCodeSame(400);
    }

    // Cas 11: envoi sans champ content renvoie 400
    public function testSendWithoutContentFieldReturns400(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-nofield@example.com', 'prenom' => 'NoField', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-nofield@example.com', 'prenom' => 'OtherNoField', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['foo' => 'bar'])
        );

        $this->assertResponseStatusCodeSame(400);
    }

    // Cas 12: envoi dans une conversation bloquee est refuse
    public function testSendMessageInBlockedConversationIsRejected(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-blocked@example.com', 'prenom' => 'MeBlocked', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-blocked@example.com', 'prenom' => 'OtherBlocked', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();

        $this->client->loginUser($other);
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

    // Cas 13: un non-participant ne peut pas envoyer de message
    public function testNonParticipantCannotSendMessage(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'send-part1@example.com', 'prenom' => 'SP1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u2 = $this->createTestUser($this->em, ['email' => 'send-part2@example.com', 'prenom' => 'SP2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $intrus = $this->createTestUser($this->em, ['email' => 'send-intrus@example.com', 'prenom' => 'SIntrus', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($u1, $u2);

        $this->client->loginUser($intrus);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Intrusion !'])
        );

        $this->assertResponseStatusCodeSame(404);
    }

    // Cas 14: conversation introuvable renvoie 404
    public function testSendToNonExistentConversationReturns404(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-notfound@example.com', 'prenom' => 'MeNotFound', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->client->loginUser($me);
        $this->client->request(
            'POST',
            '/chat/c/999999/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Test'])
        );

        $this->assertResponseStatusCodeSame(404);
    }

    // Cas 15: show d'une conversation inexistante renvoie 404
    public function testShowNonExistentConversationReturns404(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-show404@example.com', 'prenom' => 'Show404', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat/c/999999');

        $this->assertResponseStatusCodeSame(404);
    }

    // Cas 16: bloquer redirige vers l'index
    public function testBlockConversationRedirectsToIndex(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-block@example.com', 'prenom' => 'MeBlock', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-block@example.com', 'prenom' => 'OtherBlock', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $csrfToken = $this->csrfFromConversationPage(
            $conversation->getId(),
            '/chat/c/' . $conversation->getId() . '/bloquer'
        );

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/chat');
    }

    // Cas 17: signaler redirige vers l'index
    public function testReportConversationRedirectsToIndex(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-report@example.com', 'prenom' => 'MeReport', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-report@example.com', 'prenom' => 'OtherReport', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/signaler');

        $this->assertResponseRedirects('/chat');
    }

    // Cas 18: Pusher auth accepte un participant
    public function testPusherAuthAcceptsParticipant(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-pusher@example.com', 'prenom' => 'MePush', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-pusher@example.com', 'prenom' => 'OtherPush', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-conversation.' . $conversation->getId()
        ]);

        $this->assertResponseIsSuccessful();
    }

    // Cas 19: Pusher auth refuse un intrus
    public function testPusherAuthRejectsNonParticipant(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'pusher-p1@example.com', 'prenom' => 'PP1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u2 = $this->createTestUser($this->em, ['email' => 'pusher-p2@example.com', 'prenom' => 'PP2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $intrus = $this->createTestUser($this->em, ['email' => 'pusher-intrus@example.com', 'prenom' => 'PIntrus', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($u1, $u2);

        $this->client->loginUser($intrus);
        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-conversation.' . $conversation->getId()
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    // Cas 20: Pusher auth refuse sans parametres
    public function testPusherAuthRejectsWithoutParameters(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-pusher-noparam@example.com', 'prenom' => 'NoParam', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/pusher/auth');

        $this->assertResponseStatusCodeSame(403);
    }

    // Cas 21: Pusher auth refuse un channel invalide
    public function testPusherAuthRejectsInvalidChannel(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-pusher-invalid@example.com', 'prenom' => 'InvalidChan', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/pusher/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'invalid-channel'
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    // Cas 22: les messages sont affiches dans la conversation
    public function testMessagesAreDisplayedInConversation(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-display@example.com', 'prenom' => 'MeDisplay', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-display@example.com', 'prenom' => 'OtherDisplay', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $this->createMessage($conversation, $other, 'Salut toi !');
        $this->createMessage($conversation, $me, 'Hey !');

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Salut toi !');
        $this->assertSelectorTextContains('body', 'Hey !');
    }

    // Cas 23: l'autre participant est affiche dans la conversation
    public function testOtherParticipantIsDisplayed(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-other@example.com', 'prenom' => 'MeOther', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-other@example.com', 'prenom' => 'Juliette', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Juliette');
    }

    // Cas 24: les messages envoyes par moi ne sont pas marques comme lus par markAsRead
    public function testOwnMessagesNotMarkedAsReadByMarkAsRead(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-own-msg@example.com', 'prenom' => 'MeOwn', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-own-msg@example.com', 'prenom' => 'OtherOwn', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $myMsg = $this->createMessage($conversation, $me, 'Mon propre message', false);
        $myMsgId = $myMsg->getId();

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $this->em->clear();
        $reloaded = $this->em->getRepository(Message::class)->find($myMsgId);
        $this->assertFalse($reloaded->isLu());
    }

    // ========================================================================
    //  TESTS BLOCAGE / DÉBLOCAGE DE CONVERSATION
    // ========================================================================

    // Cas 25: bloquer une conversation la marque comme bloquee en base
    public function testBlockConversationSetsBlockedInDatabase(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-block-db@example.com', 'prenom' => 'MeBlockDB', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-block-db@example.com', 'prenom' => 'OtherBlockDB', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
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
        $this->assertTrue($reloaded->isBloquee());
        $this->assertSame($me->getId(), $reloaded->getBloqueur()->getId());
    }

    // Cas 26: apres blocage, le bloqueur ne peut pas envoyer de message
    public function testBlockerCannotSendMessageAfterBlocking(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-block-send@example.com', 'prenom' => 'MeBlockSend', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-block-send@example.com', 'prenom' => 'OtherBlockSend', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();

        $this->client->loginUser($me);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Message du bloqueur'])
        );

        $this->assertResponseStatusCodeSame(403);
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('Conversation bloquée.', $response['error']);
    }

    // Cas 27: apres blocage, le bloque ne peut pas envoyer de message
    public function testBlockedUserCannotSendMessage(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-blocked-send@example.com', 'prenom' => 'MeBlockedSend', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-blocked-send@example.com', 'prenom' => 'OtherBlockedSend', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();

        $this->client->loginUser($other);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Message du bloque'])
        );

        $this->assertResponseStatusCodeSame(403);
    }

    // Cas 28: la conversation bloquee reste accessible en lecture
    public function testBlockedConversationStillReadable(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-block-read@example.com', 'prenom' => 'MeBlockRead', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-block-read@example.com', 'prenom' => 'OtherBlockRead', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $this->createMessage($conversation, $other, 'Message avant blocage');
        $conversation->bloquer($me);
        $this->em->flush();

        // Le bloqueur peut lire
        $this->client->loginUser($me);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Message avant blocage');
        $this->assertSelectorTextContains('body', 'bloquée');

        // Le bloque peut aussi lire
        $this->client->loginUser($other);
        $this->client->request('GET', '/chat/c/' . $conversation->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Message avant blocage');
    }

    // Cas 29: le bloqueur peut debloquer la conversation
    public function testBlockerCanUnblockConversation(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-unblock@example.com', 'prenom' => 'MeUnblock', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-unblock@example.com', 'prenom' => 'OtherUnblock', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();

        $this->client->loginUser($me);
        $crawler = $this->client->request('GET', '/chat/c/' . $conversation->getId());

        $csrfToken = $crawler->filter('form[action*="debloquer"] input[name="_token"]')->first()->attr('value');

        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/chat/c/' . $conversation->getId());

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertFalse($reloaded->isBloquee());
        $this->assertNull($reloaded->getBloqueur());
    }

    // Cas 30: le bloque ne peut PAS debloquer la conversation
    public function testBlockedUserCannotUnblock(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-nounblock@example.com', 'prenom' => 'MeNoUnblock', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-nounblock@example.com', 'prenom' => 'OtherNoUnblock', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();

        $this->client->loginUser($me);
        $csrfToken = $this->csrfFromConversationPage(
            $conversation->getId(),
            '/chat/c/' . $conversation->getId() . '/debloquer'
        );

        $this->client->loginUser($other);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/chat');

        $this->em->clear();
        $reloaded = $this->em->getRepository(Conversation::class)->find($conversation->getId());
        $this->assertTrue($reloaded->isBloquee());
    }

    // Cas 31: apres deblocage, les messages peuvent a nouveau etre envoyes
    public function testSendMessagePossibleAfterUnblock(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-afterunblock@example.com', 'prenom' => 'MeAfter', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-afterunblock@example.com', 'prenom' => 'OtherAfter', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();
        $conversation->debloquer();
        $this->em->flush();

        $this->client->loginUser($other);
        $this->client->request(
            'POST',
            '/chat/c/' . $conversation->getId() . '/send',
            [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['content' => 'Message apres deblocage'])
        );

        $this->assertResponseIsSuccessful();
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('ok', $response['status']);
    }

    // Cas 32: un non-participant ne peut pas bloquer
    public function testNonParticipantCannotBlock(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'block-p1@example.com', 'prenom' => 'BP1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u2 = $this->createTestUser($this->em, ['email' => 'block-p2@example.com', 'prenom' => 'BP2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $intrus = $this->createTestUser($this->em, ['email' => 'block-intrus@example.com', 'prenom' => 'BIntrus', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($u1, $u2);

        $this->client->loginUser($intrus);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', [
            '_token' => 'any_token',
        ]);

        $this->assertResponseStatusCodeSame(404);
    }

    // Cas 33: un non-participant ne peut pas debloquer
    public function testNonParticipantCannotUnblock(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'unblock-p1@example.com', 'prenom' => 'UP1', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $u2 = $this->createTestUser($this->em, ['email' => 'unblock-p2@example.com', 'prenom' => 'UP2', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $intrus = $this->createTestUser($this->em, ['email' => 'unblock-intrus@example.com', 'prenom' => 'UIntrus', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($u1, $u2);
        $conversation->bloquer($u1);
        $this->em->flush();

        $this->client->loginUser($intrus);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', [
            '_token' => 'any_token',
        ]);

        $this->assertResponseStatusCodeSame(404);
    }

    // Cas 34: token CSRF invalide est refuse pour le blocage
    public function testBlockWithInvalidCsrfTokenIsRejected(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-csrf-block@example.com', 'prenom' => 'MeCsrf', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-csrf-block@example.com', 'prenom' => 'OtherCsrf', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/bloquer', [
            '_token' => 'invalid_token',
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    // Cas 35: token CSRF invalide est refuse pour le deblocage
    public function testUnblockWithInvalidCsrfTokenIsRejected(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-csrf-unblock@example.com', 'prenom' => 'MeCsrfU', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-csrf-unblock@example.com', 'prenom' => 'OtherCsrfU', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/c/' . $conversation->getId() . '/debloquer', [
            '_token' => 'invalid_token',
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    // Cas 36: la sidebar affiche l'indicateur de conversation bloquee
    public function testSidebarShowsBlockedIndicator(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-sidebar-block@example.com', 'prenom' => 'MeSidebar', 'statutCompte' => Utilisateur::STATUT_ACTIF]);
        $other = $this->createTestUser($this->em, ['email' => 'other-sidebar-block@example.com', 'prenom' => 'OtherSidebar', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $conversation = $this->createConversation($me, $other);
        $conversation->bloquer($me);
        $this->em->flush();

        $this->client->loginUser($me);
        $this->client->request('GET', '/chat');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Bloquée');
    }

    // Cas 37: bloquer une conversation inexistante renvoie 404
    public function testBlockNonExistentConversationReturns404(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-block-404@example.com', 'prenom' => 'MeBlock404', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/c/999999/bloquer', [
            '_token' => 'any_token',
        ]);

        $this->assertResponseStatusCodeSame(404);
    }

    // Cas 38: debloquer une conversation inexistante renvoie 404
    public function testUnblockNonExistentConversationReturns404(): void
    {
        $me = $this->createTestUser($this->em, ['email' => 'me-unblock-404@example.com', 'prenom' => 'MeUnblock404', 'statutCompte' => Utilisateur::STATUT_ACTIF]);

        $this->client->loginUser($me);
        $this->client->request('POST', '/chat/c/999999/debloquer', [
            '_token' => 'any_token',
        ]);

        $this->assertResponseStatusCodeSame(404);
    }
}
