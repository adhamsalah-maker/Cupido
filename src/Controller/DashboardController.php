<?php

namespace App\Controller;

use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')] // On protège l'accès
class DashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'app_dashboard')]
    public function index(UtilisateurRepository $utilisateurRepository): Response
    {
        /** @var \App\Entity\Utilisateur $user */
        $user = $this->getUser();

        // On utilise la méthode findRecommandations qu'on a créée dans le Repository
        $suggestions = $utilisateurRepository->findRecommandations($user);

        return $this->render('dashboard/index.html.twig', [
            'controller_name' => 'DashboardController',
            'suggestions' => $suggestions, // <-- C'est ça qui permet d'afficher les profils
        ]);
    }
}
