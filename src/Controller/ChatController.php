<?php

namespace App\Controller;

use App\Entity\Message;
use App\Entity\Utilisateur;
use App\Repository\ConversationRepository;
use App\Repository\LikeRepository;
use App\Repository\MessageRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use GuzzleHttp\Exception\GuzzleException;
use Pusher\ApiErrorException;
use Pusher\Pusher;
use Pusher\PusherException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/chat')]
#[IsGranted('ROLE_USER')]
class ChatController extends AbstractController {
    public function __construct(
        private readonly Pusher                 $pusher,
        private readonly EntityManagerInterface $em,
        private readonly ConversationRepository $conversationRepo,
        private readonly MessageRepository      $messageRepo,
        private readonly UtilisateurRepository  $utilisateurRepo,
        private readonly LikeRepository         $likeRepo,
    ) {}

    #[Route('', name: 'chat_index', methods: ['GET'])]
    public function index(): Response {
        $me = $this->getUser(); /** @var Utilisateur $me */
        $conversations = $this->conversationRepo->findForUser($me);

        return $this->render('chat/index.html.twig', [
            'conversations' => $conversations,
            'unread_counts' => $this->messageRepo->countUnreadByConversation($conversations, $me),
            'conversation'  => null,
            'other'         => null,
            'messages'      => [],
            'channel'       => null,
        ]);
    }

    #[Route('/c/{conversationId}', name: 'chat_show', methods: ['GET'])]
    public function show(int $conversationId): Response {
        $me           = $this->getUser(); /** @var Utilisateur $me */
        $conversation = $this->conversationRepo->find($conversationId);

        if (!$conversation || !$conversation->estParticipant($me)) {
            throw $this->createNotFoundException();
        }

        $other = $conversation->getUtilisateur1() === $me
            ? $conversation->getUtilisateur2()
            : $conversation->getUtilisateur1();

        $this->messageRepo->markAsRead($conversation, $me);
        $conversations = $this->conversationRepo->findForUser($me);

        return $this->render('chat/index.html.twig', [
            'conversations' => $conversations,
            'unread_counts' => $this->messageRepo->countUnreadByConversation($conversations, $me),
            'conversation'  => $conversation,
            'other'         => $other,
            'messages'      => $this->messageRepo->findByConversation($conversation),
            'channel'       => 'private-conversation.' . $conversation->getId(),
        ]);
    }

    #[Route('/c/{conversationId}/bloquer', name: 'chat_block', methods: ['POST'])]
    public function block(int $conversationId, Request $request): Response {
        $me           = $this->getUser(); /** @var Utilisateur $me */
        $conversation = $this->conversationRepo->find($conversationId);

        if (!$conversation || !$conversation->estParticipant($me)) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('block_' . $conversation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        $conversation->bloquer($me);
        $this->em->flush();

        $this->addFlash('success', 'Conversation bloquée.');

        return $this->redirectToRoute('chat_index');
    }

    #[Route('/c/{conversationId}/debloquer', name: 'chat_unblock', methods: ['POST'])]
    public function unblock(int $conversationId, Request $request): Response {
        $me           = $this->getUser(); /** @var Utilisateur $me */
        $conversation = $this->conversationRepo->find($conversationId);

        if (!$conversation || !$conversation->estParticipant($me)) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid('unblock_' . $conversation->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if (!$conversation->isBloquee() || $conversation->getBloqueur() !== $me) {
            $this->addFlash('error', 'Vous ne pouvez pas débloquer cette conversation.');
            return $this->redirectToRoute('chat_index');
        }

        $conversation->debloquer();
        $this->em->flush();

        $this->addFlash('success', 'Conversation débloquée.');

        return $this->redirectToRoute('chat_show', ['conversationId' => $conversation->getId()]);
    }

    #[Route('/c/{conversationId}/signaler', name: 'chat_report', methods: ['POST'])]
    public function report(int $conversationId, Request $request): Response {
        $me = $this->getUser(); /** @var Utilisateur $me */
        $conversation = $this->conversationRepo->find($conversationId);

        // Si la conversation n'existe pas ou si l'utilisateur n'en fait pas partie
        if (!$conversation || !$conversation->estParticipant($me)) {
            throw $this->createNotFoundException();
        }

        // On récupère le champ 'raison' envoyé par le formulaire POST
        $raison = $request->request->get('raison');

        // Création de l'entité Signalement (Type Conversation)
        $signalement = new \App\Entity\Signalement(
            \App\Entity\Signalement::TYPE_CONVERSATION,
            $conversation->getId(),
            $me,
            $raison
        );

        $this->em->persist($signalement);
        $this->em->flush();

        $this->addFlash('success', 'Conversation signalée aux modérateurs.');

        return $this->redirectToRoute('chat_index');
    }

    /**
     * @throws PusherException
     * @throws ApiErrorException
     * @throws GuzzleException
     */
    #[Route('/c/{conversationId}/send', name: 'chat_send', methods: ['POST'])]
    public function send(int $conversationId, Request $request): JsonResponse {
        $me           = $this->getUser(); /** @var Utilisateur $me */
        $conversation = $this->conversationRepo->find($conversationId);

        if (!$conversation || !$conversation->estParticipant($me)) {
            return $this->json(['error' => 'Conversation introuvable.'], 404);
        }

        if ($conversation->isBloquee()) {
            return $this->json(['error' => 'Conversation bloquée.'], 403);
        }

        $content = trim($request->toArray()['content'] ?? '');
        if ($content === '') {
            return $this->json(['error' => 'Message vide.'], 400);
        }

        $message = new Message($conversation, $me, $content);
        $this->em->persist($message);
        $this->em->flush();

        $this->pusher->trigger(
            'private-conversation.' . $conversation->getId(),
            'new-message',
            [
                'id'        => $message->getId(),
                'content'   => $message->getContenu(),
                'sender_id' => $me->getId(),
                'time'      => $message->getDateEnvoi()->format('H:i'),
            ]
        );

        // Notifier le destinataire en temps réel des nouveau messages
        $receiver = ($conversation->getUtilisateur1() === $me) ? $conversation->getUtilisateur2() : $conversation->getUtilisateur1();

        $this->pusher->trigger(
            'private-user.' . $receiver->getId(),
            'new-message-notification',
            [
                'sender_name'     => $me->getPrenom(),
                'content'         => mb_strlen($message->getContenu()) > 60 ? mb_substr($message->getContenu(), 0, 60) . '…' : $message->getContenu(),
                'conversation_id' => $conversation->getId(),
                'time'            => $message->getDateEnvoi()->format('H:i'),
            ]
        );

        return $this->json(['status' => 'ok']);
    }

    /**
     * @throws PusherException
     */
    #[Route('/pusher/auth', name: 'chat_pusher_auth', methods: ['POST'])]
    public function pusherAuth(Request $request): Response {
        $socketId = $request->request->get('socket_id');
        $channelName = $request->request->get('channel_name');

        if (!$socketId || !$channelName) {
            throw $this->createAccessDeniedException();
        }

        $me = $this->getUser(); /** @var Utilisateur $me */

        if (preg_match('/^private-conversation\.(\d+)$/', $channelName, $matches)) {
            $conversationId = (int)$matches[1];
            $conversation = $this->conversationRepo->find($conversationId);

            if (!$conversation || !$conversation->estParticipant($me)) {
                throw $this->createAccessDeniedException();
            }

            $auth = $this->pusher->socket_auth($channelName, $socketId);

            return new Response($auth);
        }

        // Autoriser le canal privé de l'utilisateur connecté
        if ($channelName === 'private-user.' . $me->getId()) {
            $auth = $this->pusher->socket_auth($channelName, $socketId);
            return new Response($auth);
        }

        throw $this->createAccessDeniedException();
    }
}
