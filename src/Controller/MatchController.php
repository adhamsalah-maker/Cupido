<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\LikeRepository;
use App\Repository\ConversationRepository;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class MatchController extends AbstractController
{
    #[Route('/matches', name: 'app_matches', methods: ['GET'])]
    public function index(
        LikeRepository $likeRepository,
        ConversationRepository $conversationRepo,
        NotificationRepository $notificationRepository,
        EntityManagerInterface $em
    ): Response {
        /** @var Utilisateur $currentUser */
        $currentUser = $this->getUser();

        $notificationRepository->markUnreadMatchesAsRead($currentUser);
        $em->clear();
        /** @var Utilisateur $currentUser */
        $currentUser = $em->getRepository(Utilisateur::class)->find($currentUser->getId());

        $likes = $likeRepository->findMatchesForUser($currentUser);

        // Pour chaque match, on récupère l'autre utilisateur et la conversation
        $matches = [];
        foreach ($likes as $like) {
            $autreUser = $like->getEmetteur() === $currentUser
                ? $like->getCible()
                : $like->getEmetteur();

            $conversation = $conversationRepo->findOrCreate($currentUser, $autreUser, $em);

            $matches[] = [
                'profil'       => $autreUser,
                'conversation' => $conversation,
                'dateLike'     => $like->getDateLike(),
                'elapsed'      => $this->getElapsed($like->getDateLike()),
            ];
        }

        return $this->render('matches/index.html.twig', [
            'matches' => $matches,
        ]);
    }
    private function getElapsed(\DateTimeImmutable $date): string
    {
        $diff = $date->diff(new \DateTimeImmutable());

        if ($diff->y > 0)  return 'Il y a ' . $diff->y . ' an' . ($diff->y > 1 ? 's' : '');
        if ($diff->m > 0)  return 'Il y a ' . $diff->m . ' mois';
        if ($diff->d > 0)  return 'Il y a ' . $diff->d . ' jour' . ($diff->d > 1 ? 's' : '');
        if ($diff->h > 0)  return 'Il y a ' . $diff->h . ' heure' . ($diff->h > 1 ? 's' : '');
        if ($diff->i > 0)  return 'Il y a ' . $diff->i . ' minute' . ($diff->i > 1 ? 's' : '');

        return 'À l\'instant';
    }
}
