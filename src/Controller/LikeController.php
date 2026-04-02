<?php

namespace App\Controller;

use App\Entity\Like;
use App\Entity\Utilisateur;
use App\Repository\ConversationRepository;
use App\Repository\LikeRepository;
use App\Service\NotificationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Pusher\Pusher;

#[IsGranted('ROLE_USER')]
class LikeController extends AbstractController
{
    public function __construct(
        private readonly ConversationRepository $conversationRepo,
        private readonly NotificationManager $notificationManager,
        private readonly Pusher $pusher,
    ) {}

    #[Route('/action/like/{id}', name: 'app_action_like', methods: ['POST'])]
    public function like(
        Utilisateur $targetUser,
        EntityManagerInterface $entityManager,
        LikeRepository $likeRepository,
    ): JsonResponse
    {
        /** @var Utilisateur $currentUser */
        $currentUser = $this->getUser();

        if ($currentUser === $targetUser) {
            return $this->json(['message' => 'Action impossible'], 400);
        }

        // 1. Vérifier si une interaction existe déjà (Like OU Pass)
        $existingLike = $likeRepository->findExistingLike($currentUser, $targetUser);

        if ($existingLike && $existingLike->getType() === 'LIKE') {
            return $this->json(['message' => 'Déjà interagi'], 200);
        }

        // 2. Créer le LIKE ou convertir un PASS existant en LIKE
        $like = $existingLike ?? new Like($currentUser, $targetUser);
        $like->setType('LIKE');
        $like->setEstMatch(false);
        $like->setDateLike(new \DateTimeImmutable());

        // 3. Vérifier le Match Réciproque
        $reciprocalLike = $likeRepository->findReciprocalLike($currentUser, $targetUser);

        // On vérifie que l'autre a liké ET que c'est bien un 'LIKE' (pas un 'PASS')
        if ($reciprocalLike && $reciprocalLike->getType() === 'LIKE') {
            $like->setEstMatch(true);
            $reciprocalLike->setEstMatch(true);

            $entityManager->persist($like);

            // Creer la conversation si besoin
            $this->conversationRepo->findOrCreate($currentUser, $targetUser, $entityManager);

            // Notifier les deux utilisateurs
            $this->notificationManager->notify(
                $currentUser,
                NotificationManager::TYPE_MATCH,
                'Nouveau match avec ' . $targetUser->getPrenom() . '.'
            );
            $this->notificationManager->notify(
                $targetUser,
                NotificationManager::TYPE_MATCH,
                'Nouveau match avec ' . $currentUser->getPrenom() . '.'
            );

            // 🔥 NOTIF LIVE AVEC PUSHER

            $this->pusher->trigger(
                'private-user-' . $targetUser->getId(),
                'new-match',
                [
                    'message' => 'Nouveau match !',
                    'user' => $currentUser->getPrenom()
                ]
            );

            $this->pusher->trigger(
                'private-user-' . $currentUser->getId(),
                'new-match',
                [
                    'message' => 'Nouveau match !',
                    'user' => $targetUser->getPrenom()
                ]
            );

            $entityManager->flush();

            return $this->json([
                'match' => true,
                'message' => $targetUser->getPrenom()
            ]);
        }

        $entityManager->persist($like);
        $entityManager->flush();

        return $this->json(['match' => false, 'message' => 'Like enregistré']);
    }

    #[Route('/action/pass/{id}', name: 'app_action_pass', methods: ['POST'])]
    public function pass(
        Utilisateur $targetUser,
        EntityManagerInterface $entityManager,
        LikeRepository $likeRepository
    ): JsonResponse
    {
        /** @var Utilisateur $currentUser */
        $currentUser = $this->getUser();

        // 1. Vérifier si déjà interagi
        $existingLike = $likeRepository->findExistingLike($currentUser, $targetUser);
        if ($existingLike) {
            if ($existingLike->getType() === 'PASS') {
                $existingLike->setDateLike(new \DateTimeImmutable());
                $entityManager->flush();

                return $this->json(['message' => 'Profil passé avec succès']);
            }

            return $this->json(['message' => 'Déjà passé'], 200);
        }

        // 2. Créer le PASS
        $pass = new Like($currentUser, $targetUser);
        $pass->setType('PASS');     // <--- On précise que c'est un PASS
        $pass->setEstMatch(false);

        $entityManager->persist($pass);
        $entityManager->flush();

        return $this->json(['message' => 'Profil passé avec succès']);
    }
}
