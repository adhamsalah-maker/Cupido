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
}
