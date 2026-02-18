<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')] // On protège l'accès
class DiscoverController extends AbstractController {
    #[Route('/discover', name: 'app_discover')]
    public function index(UtilisateurRepository $utilisateurRepository): Response {
        /** @var Utilisateur $user */
        $user = $this->getUser();

        $suggestions = $utilisateurRepository->findRecommandations($user);

        return $this->render('discover/index.html.twig', [
            'suggestions' => $suggestions,
        ]);
    }
}
