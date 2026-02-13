<?php

namespace App\Controller;

use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DiscoveryController extends AbstractController
{
    #[Route('/decouvrir', name: 'app_decouvrir')]
    public function decouvrir(UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateurConnecte = $this->getUser();

        if (!$utilisateurConnecte) {
            throw $this->createAccessDeniedException();
        }

        $profils = $utilisateurRepository->findProfilsRecommandes($utilisateurConnecte);

        return $this->render('discovery/index.html.twig', [
            'profils' => $profils,
        ]);
    }
}
