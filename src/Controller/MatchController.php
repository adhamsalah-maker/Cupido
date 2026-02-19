<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\LikeRepository;
use App\Repository\ConversationRepository;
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
        EntityManagerInterface $em
    ): Response {
        /** @var Utilisateur $currentUser */
        $currentUser = $this->getUser();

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
            ];
        }

        return $this->render('matches/index.html.twig', [
            'matches' => $matches,
        ]);
    }
}
