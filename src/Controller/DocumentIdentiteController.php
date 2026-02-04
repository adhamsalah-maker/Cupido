<?php

namespace App\Controller;

use App\Entity\DocumentIdentite;
use App\Entity\Utilisateur;
use App\Form\DocumentIdentiteUploadType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;

class DocumentIdentiteController extends AbstractController
{
    #[Route('/register/identity', name: 'app_register_identity')]
    public function upload(
        Request $request,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        string $identityDocumentsDir
    ): Response {
        $userId = $request->getSession()->get('registration_user_id');
        if (!$userId) {
            return $this->redirectToRoute('app_register');
        }

        /** @var Utilisateur|null $user */
        $user = $entityManager->getRepository(Utilisateur::class)->find($userId);
        if (!$user) {
            $request->getSession()->remove('registration_user_id');
            return $this->redirectToRoute('app_register');
        }

        $form = $this->createForm(DocumentIdentiteUploadType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $typeDocument = (string) $form->get('typeDocument')->getData();

            $uploadedFile = $form->get('fichier')->getData();
            if ($uploadedFile) {
                $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
                $safeFilename = $slugger->slug($originalFilename);
                $newFilename = $safeFilename.'-'.uniqid('', true).'.'.$uploadedFile->guessExtension();

                if (!is_dir($identityDocumentsDir)) {
                    // Dossier privé (hors /public)
                    @mkdir($identityDocumentsDir, 0775, true);
                }

                try {
                    $uploadedFile->move($identityDocumentsDir, $newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'Impossible d\'enregistrer le document. Réessayez.');
                    return $this->redirectToRoute('app_register_identity');
                }

                $document = new DocumentIdentite($user, $typeDocument, $newFilename);
                $entityManager->persist($document);

                $user->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_VALIDATION);

                $entityManager->flush();

                $request->getSession()->remove('registration_user_id');

                $this->addFlash('success', 'Document transmis. Un modérateur va vérifier votre inscription.');

                return $this->redirectToRoute('app_sign_in');
            }
        }

        return $this->render('registration/document_identite.html.twig', [
            'form' => $form,
        ]);
    }
}
