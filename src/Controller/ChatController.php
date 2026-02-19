<?php

namespace App\Controller;

use App\Entity\Message;
use App\Entity\Utilisateur;
use App\Repository\ConversationRepository;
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
    ) {}

    #[Route('', name: 'chat_index', methods: ['GET'])]
    public function index(): Response {
        $me = $this->getUser(); /** @var Utilisateur $me */

        return $this->render('chat/index.html.twig', [
            'conversations' => $this->conversationRepo->findForUser($me),
            'conversation'  => null,
            'other'         => null,
            'messages'      => [],
            'channel'       => null,
        ]);
    }

    #[Route('/{userId}', name: 'chat_show', methods: ['GET'])]
    public function show(int $userId): Response {
        $me    = $this->getUser(); /** @var Utilisateur $me */
        $other = $this->utilisateurRepo->find($userId);

        if (!$other || $other->getId() === $me->getId()) {
            throw $this->createNotFoundException();
        }

        $conversation = $this->conversationRepo->findOrCreate($me, $other, $this->em);

        if ($conversation->isBloquee()) {
            throw $this->createAccessDeniedException('Cette conversation est bloquée.');
        }

        $this->messageRepo->markAsRead($conversation, $me);

        return $this->render('chat/index.html.twig', [
            'conversations' => $this->conversationRepo->findForUser($me),
            'conversation'  => $conversation,
            'other'         => $other,
            'messages'      => $this->messageRepo->findByConversation($conversation),
            'channel'       => 'private-conversation.' . $conversation->getId(),
        ]);
    }

    #[Route('/{userId}/bloquer', name: 'chat_block', methods: ['POST'])]
    public function block(int $userId): Response {
        // TODO
        $this->addFlash('success', 'Utilisateur bloqué.');

        return $this->redirectToRoute('chat_index');
    }

    #[Route('/{userId}/signaler', name: 'chat_report', methods: ['POST'])]
    public function report(int $userId): Response {
        // TODO
        $this->addFlash('success', 'Utilisateur signalé.');

        return $this->redirectToRoute('chat_index');
    }

    /**
     * @throws PusherException
     * @throws ApiErrorException
     * @throws GuzzleException
     */
    #[Route('/{userId}/send', name: 'chat_send', methods: ['POST'])]
    public function send(int $userId, Request $request): JsonResponse {
        $me    = $this->getUser(); /** @var Utilisateur $me */
        $other = $this->utilisateurRepo->find($userId);

        if (!$other) {
            return $this->json(['error' => 'Utilisateur introuvable.'], 404);
        }

        $conversation = $this->conversationRepo->findOrCreate($me, $other, $this->em);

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

        if (preg_match('/^private-conversation\.(\d+)$/', $channelName, $matches)) {
            $conversationId = (int)$matches[1];
            $conversation = $this->conversationRepo->find($conversationId);

            $me = $this->getUser(); /** @var Utilisateur $me */

            if (!$conversation || !$conversation->estParticipant($me)) {
                throw $this->createAccessDeniedException();
            }

            $auth = $this->pusher->socket_auth($channelName, $socketId);

            return new Response($auth);
        }

        throw $this->createAccessDeniedException();
    }
}
