<?php

namespace App\Controller;

use App\Entity\DocumentIdentite;
use App\Entity\Utilisateur;
use App\Form\DocumentIdentiteUploadType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

class DocumentIdentiteController extends AbstractController
{
    #[Route('/register/identity', name: 'app_register_identity')]
    public function upload(
        Request $request,
        EntityManagerInterface $entityManager,
        SluggerInterface $slugger,
        string $identityDocumentsDir,
        MailerInterface $mailer,
        string $fromEmail
    ): Response {
        $user = $this->getUser();

        if ($user instanceof Utilisateur) {
            $utilisateur = $user;
        } else {
            $userId = $request->getSession()->get('registration_user_id');
            if (!$userId) {
                return $this->redirectToRoute('app_register');
            }

            $utilisateur = $entityManager->getRepository(Utilisateur::class)->find($userId);
            if (!$utilisateur) {
                $request->getSession()->remove('registration_user_id');
                return $this->redirectToRoute('app_register');
            }
        }

        // On n'autorise l'upload que si le compte attend un document
        if ($utilisateur->getStatutCompte() !== Utilisateur::STATUT_EN_ATTENTE_DOC) {
            $this->addFlash('error', 'Votre compte ne nécessite pas de document pour le moment.');
            return $this->redirectToRoute('app_home_page');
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

                // Dossier privé (hors /public)
                if (!is_dir($identityDocumentsDir)) {
                    @mkdir($identityDocumentsDir, 0775, true);
                }

                try {
                    $uploadedFile->move($identityDocumentsDir, $newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'Impossible d\'enregistrer le document. Réessayez.');
                    return $this->redirectToRoute('app_register_identity');
                }

                // Sauvegarde de l'entité + passage du statut à en attente de validation
                $document = new DocumentIdentite($utilisateur, $typeDocument, $newFilename);
                $entityManager->persist($document);

                $utilisateur->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_VALIDATION);

                $entityManager->flush();

                try {
                    $email = (new TemplatedEmail())
                        ->from($fromEmail)
                        ->to($utilisateur->getEmail())
                        ->subject('Inscription Reçue - Cupido')
                        ->htmlTemplate('emails/registration_success.html.twig')
                        ->context([
                            'user' => $utilisateur,
                        ]);

                    $mailer->send($email);
                } catch (\Exception $e) {}

                $request->getSession()->remove('registration_user_id');

                $this->addFlash('success', 'Document transmis. Un modérateur va vérifier votre inscription.');

                // Si l'utilisateur est connecté, il doit être déconnecté, car il passe en attente validation.
                if ($this->getUser() instanceof Utilisateur) {
                    return $this->redirectToRoute('app_logout');
                }

                return $this->redirectToRoute('app_sign_in');
            }
        }

        return $this->render('registration/document_identite.html.twig', [
            'form' => $form,
        ]);
    }
}
