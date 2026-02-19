<?php

namespace App\Controller;

use App\Entity\CentreInteret;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurCentreInteret;
use App\Form\ProfileFormType;
use App\Form\ChangePasswordFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'app_profile')]
    public function index(
        Request $request,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        UserPasswordHasherInterface $passwordHasher
    ): Response
    {
        $user = $this->getUser(); /** @var Utilisateur $user */

        if (!$user) {
            return $this->redirectToRoute('app_sign_in');
        }

        $form = $this->createForm(ProfileFormType::class, $user);
        $form->handleRequest($request);

        // Formulaire de changement de mot de passe
        $passwordForm = $this->createForm(ChangePasswordFormType::class);
        $passwordForm->handleRequest($request);

        if ($passwordForm->isSubmitted() && $passwordForm->isValid()) {
            // Récupérer le nouveau mot de passe
            $plainPassword = $passwordForm->get('plainPassword')->getData();

            // Hasher et mettre à jour le mot de passe
            $hashedPassword = $passwordHasher->hashPassword($user, $plainPassword);
            $user->setMotDePasse($hashedPassword);

            $entityManager->flush();

            $this->addFlash('success', 'Mot de passe modifié avec succès !');
            return $this->redirectToRoute('app_profile');
        }

        if ($form->isSubmitted() && $form->isValid()) {
            // Vérifier qu'il y a au moins un centre d'intérêt
            if ($user->getUtilisateurCentresInteret()->count() === 0) {
                $this->addFlash('error', 'Vous devez sélectionner au moins un centre d\'intérêt.');
                return $this->redirectToRoute('app_profile');
            }

            // Gestion de la photo de profil
            $profilePhotoFile = $form->get('profilePhoto')->getData();
            if ($profilePhotoFile) {
                $originalFilename = pathinfo($profilePhotoFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename);
                $newFilename = 'profile-' . $safeFilename . '-' . uniqid() . '.' . $profilePhotoFile->guessExtension();

                try {
                    $profilePhotoFile->move(
                        $this->getParameter('photos_directory'),
                        $newFilename
                    );

                    // Supprimer l'ancienne photo de profil si elle existe
                    $oldPhoto = $user->getPhotoProfil();
                    if ($oldPhoto) {
                        $oldPhotoPath = $this->getParameter('photos_directory') . '/' . $oldPhoto;
                        if (file_exists($oldPhotoPath)) {
                            unlink($oldPhotoPath);
                        }
                    }

                    $user->setPhotoProfil($newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'Erreur lors de l\'upload de la photo de profil');
                }
            }

            // Gestion de l'upload des photos
            $photoFiles = $form->get('newPhotos')->getData();
            if ($photoFiles) {
                foreach ($photoFiles as $photoFile) {
                    $originalFilename = pathinfo($photoFile->getClientOriginalName(), PATHINFO_FILENAME);
                    $safeFilename = $slugger->slug($originalFilename);
                    $newFilename = $safeFilename.'-'.uniqid().'.'.$photoFile->guessExtension();

                    try {
                        $photoFile->move(
                            $this->getParameter('photos_directory'),
                            $newFilename
                        );

                        // Ajoutez le nom du fichier aux photos existantes
                        $currentPhotos = $user->getPhotos() ?? [];
                        $currentPhotos[] = $newFilename;
                        $user->setPhotos($currentPhotos);
                    } catch (FileException $e) {
                        $this->addFlash('error', 'Erreur lors de l\'upload de la photo');
                    }
                }
            }

            // Mise à jour de la location
            $latitude = $form->get('latitude')->getData();
            $longitude = $form->get('longitude')->getData();

            if ($latitude !== null && $longitude !== null) {
                $lat = (float) $latitude;
                $lon = (float) $longitude;

                $pointWKT = sprintf('POINT(%F %F)', $lon, $lat);
                $user->setLocation($pointWKT);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Profil mis à jour avec succès !');

            return $this->redirectToRoute('app_profile');
        }

        // Récupérer tous les centres d'intérêt disponibles
        $tousLesCentresInteret = $entityManager->getRepository(CentreInteret::class)->findAll();

        // Récupérer les centres d'intérêt de l'utilisateur
        $centresInteretUtilisateur = $user->getUtilisateurCentresInteret()->map(
            fn($uci) => $uci->getCentreInteret()
        )->toArray();

        // Centres d'intérêt disponibles (non encore sélectionnés)
        $centresInteretDisponibles = array_filter($tousLesCentresInteret, function($ci) use ($centresInteretUtilisateur) {
            return !in_array($ci, $centresInteretUtilisateur, true);
        });

        // Check for form errors to return strictly 422 for Turbo
        $status = 200;
        if (($form->isSubmitted() && !$form->isValid()) || ($passwordForm->isSubmitted() && !$passwordForm->isValid())) {
            $status = 422;
        }

        return $this->render('profile/index.html.twig', [
            'profileForm' => $form->createView(),
            'passwordForm' => $passwordForm->createView(),
            'user' => $user,
            'centresInteretUtilisateur' => $centresInteretUtilisateur,
            'centresInteretDisponibles' => $centresInteretDisponibles,
        ], new Response(null, $status));
    }

    #[Route('/profile/centre-interet/add/{id}', name: 'app_profile_centre_interet_add', methods: ['POST'])]
    public function addCentreInteret(int $id, EntityManagerInterface $entityManager): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['error' => 'Non authentifié'], 401);
        }

        $centreInteret = $entityManager->getRepository(CentreInteret::class)->find($id);

        if (!$centreInteret) {
            return new JsonResponse(['error' => 'Centre d\'intérêt non trouvé'], 404);
        }

        // Vérifier si l'utilisateur n'a pas déjà ce centre d'intérêt
        $dejaExiste = $user->getUtilisateurCentresInteret()->exists(
            fn($key, $uci) => $uci->getCentreInteret()->getId() === $id
        );

        if ($dejaExiste) {
            return new JsonResponse(['error' => 'Centre d\'intérêt déjà ajouté'], 400);
        }

        $utilisateurCentreInteret = new UtilisateurCentreInteret($user, $centreInteret);
        $user->addUtilisateurCentreInteret($utilisateurCentreInteret);

        $entityManager->persist($utilisateurCentreInteret);
        $entityManager->flush();

        return new JsonResponse([
            'success' => true,
            'id' => $centreInteret->getId(),
            'nom' => $centreInteret->getNom()
        ]);
    }

    #[Route('/profile/centre-interet/remove/{id}', name: 'app_profile_centre_interet_remove', methods: ['POST'])]
    public function removeCentreInteret(int $id, EntityManagerInterface $entityManager): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            return new JsonResponse(['error' => 'Non authentifié'], 401);
        }

        // Vérifier qu'il reste au moins 2 centres d'intérêt avant de supprimer
        if ($user->getUtilisateurCentresInteret()->count() <= 1) {
            return new JsonResponse(['error' => 'Vous devez conserver au moins un centre d\'intérêt'], 400);
        }

        $utilisateurCentreInteret = $user->getUtilisateurCentresInteret()->filter(
            fn($uci) => $uci->getCentreInteret()->getId() === $id
        )->first();

        if (!$utilisateurCentreInteret) {
            return new JsonResponse(['error' => 'Centre d\'intérêt non trouvé'], 404);
        }

        $user->removeUtilisateurCentreInteret($utilisateurCentreInteret);
        $entityManager->remove($utilisateurCentreInteret);
        $entityManager->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/profile/photo/delete/{filename}', name: 'app_profile_photo_delete')]
    public function deletePhoto(string $filename, EntityManagerInterface $entityManager): Response
    {
        $user = $this->getUser();

        if (!$user) {
            return $this->redirectToRoute('app_sign_in');
        }

        $currentPhotos = $user->getPhotos() ?? [];
        $key = array_search($filename, $currentPhotos);

        if ($key !== false) {
            unset($currentPhotos[$key]);
            $user->setPhotos(array_values($currentPhotos));

            // Supprimez le fichier physiquement
            $photoPath = $this->getParameter('photos_directory').'/'.$filename;
            if (file_exists($photoPath)) {
                unlink($photoPath);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Photo supprimée avec succès !');
        }

        return $this->redirectToRoute('app_profile');
    }
}
