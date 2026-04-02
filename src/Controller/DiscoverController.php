<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\CentreInteretRepository;
use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class DiscoverController extends AbstractController {
    #[Route('/discover', name: 'app_discover')]
    public function index(UtilisateurRepository $utilisateurRepository, CentreInteretRepository $centreInteretRepository): Response {
        /** @var Utilisateur $user */
        $user = $this->getUser();

        $suggestions = $utilisateurRepository->findRecommandations($user);
        $centresInteret = $centreInteretRepository->findAll();

        return $this->render('discover/index.html.twig', [
            'suggestions' => $suggestions,
            'centresInteret' => $centresInteret,
        ]);
    }

    #[Route('/discover/filter', name: 'app_discover_filter', methods: ['POST'])]
    public function filter(Request $request, UtilisateurRepository $utilisateurRepository): JsonResponse {
        /** @var Utilisateur $user */
        $user = $this->getUser();

        $data = json_decode($request->getContent(), true) ?? [];

        $filters = [
            'genre' => $data['genre'] ?? null,
            'ageMin' => $data['ageMin'] ?? null,
            'ageMax' => $data['ageMax'] ?? null,
            'distanceMax' => $data['distanceMax'] ?? null,
            'centresInteret' => $data['centresInteret'] ?? [],
        ];

        $suggestions = $utilisateurRepository->findRecommandationsFiltered($user, $filters);

        $results = [];
        foreach ($suggestions as $suggestion) {
            $profil = $suggestion['profil'];
            $distance = round((float)$suggestion['distance']);

            $centresInteretNoms = [];
            foreach ($profil->getUtilisateurCentresInteret() as $uci) {
                $centresInteretNoms[] = $uci->getCentreInteret()->getNom();
            }

            $photos = $profil->getPhotos() ?? [];

            $results[] = [
                'id' => $profil->getId(),
                'prenom' => $profil->getPrenom(),
                'age' => $profil->getAge(),
                'genre' => $profil->getGenre() ?? 'N/A',
                'ville' => $profil->getVille() ?? 'Inconnu',
                'description' => $profil->getDescription() ?? 'Biographie vide...',
                'distance' => $distance,
                'photoProfil' => $profil->getPhotoProfil(),
                'photos' => $photos,
                'centresInteret' => $centresInteretNoms,
            ];
        }

        return new JsonResponse($results);
    }
}
