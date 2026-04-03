<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\ConversationRepository;
use App\Repository\LikeRepository;
use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class PublicProfileController extends AbstractController
{
    #[Route('/profil/{id}', name: 'app_public_profile_show', methods: ['GET'])]
    public function show(
        Utilisateur $profil,
        UtilisateurRepository $utilisateurRepository,
        LikeRepository $likeRepository,
        ConversationRepository $conversationRepository,
    ): Response {
        /** @var Utilisateur $viewer */
        $viewer = $this->getUser();

        if ($viewer->getId() === $profil->getId()) {
            return $this->redirectToRoute('app_profile');
        }

        $conversation = $conversationRepository->findBetween($viewer, $profil);
        $hasMatch = $likeRepository->hasMutualMatchWith($viewer, $profil);
        $isVisible = $utilisateurRepository->canProfileBeSeenBy($viewer, $profil);

        if (!$isVisible && !$hasMatch && !$conversation) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas consulter ce profil.');
        }

        $photos = [];
        if ($profil->getPhotoProfil()) {
            $photos[] = $profil->getPhotoProfil();
        }

        foreach ($profil->getPhotos() ?? [] as $photo) {
            if (!in_array($photo, $photos, true)) {
                $photos[] = $photo;
            }
        }

        return $this->render('profile/show.html.twig', [
            'profil' => $profil,
            'photos' => $photos,
            'conversation' => $conversation,
            'hasMatch' => $hasMatch,
        ]);
    }
}
