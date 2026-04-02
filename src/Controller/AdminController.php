<?php

namespace App\Controller;

use App\Entity\Conversation;
use App\Entity\DocumentIdentite;
use App\Entity\Signalement;
use App\Entity\Utilisateur;
use App\Repository\ConversationRepository;
use App\Repository\DocumentIdentiteRepository;
use App\Repository\MessageRepository;
use App\Repository\SignalementRepository;
use App\Service\MediaStorage;
use App\Service\NotificationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use App\Repository\UtilisateurRepository;


#[Route('/admin')]
final class AdminController extends AbstractController {

    public function __construct(
        private readonly DocumentIdentiteRepository $documentIdentiteRepository,
        private readonly SignalementRepository $signalementRepository,
        private readonly ConversationRepository $conversationRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerInterface $mailer,
        private readonly MediaStorage $mediaStorage,
        private readonly NotificationManager $notificationManager,
        private readonly string $fromEmail,
    ) {}

    /**
     * Admin Login Page
     */
    #[Route('', name: 'app_admin_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response {
        $user = $this->getUser();
        if ($user instanceof Utilisateur) {
            // If already authenticated as moderator, go to dashboard
            if (in_array('ROLE_MODERATEUR', $user->getRoles(), true)) {
                return $this->redirectToRoute('app_admin_dashboard');
            }

            // If authenticated but not moderator, forbid access to admin login
            $this->addFlash('error', 'Accès réservé aux modérateurs.');
            return $this->redirectToRoute('app_home_page');
        }

        // Get the login error if there is one
        $error = $authenticationUtils->getLastAuthenticationError();

        return $this->render('admin/login.html.twig', [
            'error' => $error,
        ]);
    }

    /**
     * Admin Dashboard
     */
    #[Route('/dashboard', name: 'app_admin_dashboard')]
    public function dashboard(): Response {
        $pendingCount = $this->documentIdentiteRepository->countPendingVerifications();
        $pendingReportsCount = $this->signalementRepository->count([
            'statut' => Signalement::STATUT_EN_ATTENTE,
        ]);

        return $this->render('admin/dashboard.html.twig', [
            'pending_verifications' => $pendingCount,
            'pending_reports' => $pendingReportsCount,
        ]);
    }

    /**
     * ID Verification Queue
     */
    #[Route('/verification', name: 'app_admin_verification')]
    public function verification(): Response {
        $pendingDocuments = $this->documentIdentiteRepository->findPendingVerifications();

        return $this->render('admin/verification.html.twig', [
            'documents' => $pendingDocuments,
        ]);
    }

    /**
     * Reports Moderation Queue
     */
    #[Route('/reports', name: 'app_admin_reports')]
    public function reports(): Response {
        $pendingReports = $this->signalementRepository->findBy(
            ['statut' => Signalement::STATUT_EN_ATTENTE],
            ['dateSignalement' => 'DESC']
        );

        return $this->render('admin/reports.html.twig', [
            'reports' => $pendingReports,
        ]);
    }

    /**
     * View single report for verification
     */
    #[Route('/reports/{id}', name: 'app_admin_reports_detail')]
    public function reportsDetail(int $id): Response
    {
        $report = $this->signalementRepository->find($id);

        if (!$report || $report->getStatut() !== Signalement::STATUT_EN_ATTENTE) {
            $this->addFlash('error', 'Signalement non trouve ou deja traite.');
            return $this->redirectToRoute('app_admin_reports');
        }

        $profileLinks = [[
            'label' => 'Voir profil du signalant',
            'route' => 'admin_utilisateur_detail',
            'params' => ['id' => $report->getUtilisateurSignalant()->getId()],
        ]];

        $conversationHistoryRoute = null;
        $conversationHistoryRouteParams = [];

        if ($report->getTypeCible() === Signalement::TYPE_CONVERSATION) {
            $conversation = $this->conversationRepository->find($report->getIdCible());
            if ($conversation instanceof Conversation) {
                $conversationHistoryRoute = 'admin_conversation_history';
                $conversationHistoryRouteParams = ['id' => $conversation->getId()];

                $otherParticipant = $conversation->getUtilisateur1()->getId() === $report->getUtilisateurSignalant()->getId()
                    ? $conversation->getUtilisateur2()
                    : $conversation->getUtilisateur1();

                if ($otherParticipant->getId() !== $report->getUtilisateurSignalant()->getId()) {
                    $profileLinks[] = [
                        'label' => 'Voir profil de ' . ($otherParticipant->getPrenom() ?? 'l’autre participant'),
                        'route' => 'admin_utilisateur_detail',
                        'params' => ['id' => $otherParticipant->getId()],
                    ];
                }
            }
        }

        if ($report->getTypeCible() === Signalement::TYPE_PROFIL) {
            $targetUser = $this->entityManager->getRepository(Utilisateur::class)->find($report->getIdCible());
            if ($targetUser instanceof Utilisateur) {
                $profileLinks[] = [
                    'label' => 'Voir profil signalé',
                    'route' => 'admin_utilisateur_detail',
                    'params' => ['id' => $targetUser->getId()],
                ];
            }
        }

        return $this->render('admin/reports_detail.html.twig', [
            'report' => $report,
            'profile_links' => $profileLinks,
            'conversation_history_route' => $conversationHistoryRoute,
            'conversation_history_route_params' => $conversationHistoryRouteParams,
        ]);
    }

    #[Route('/conversations/{id}', name: 'admin_conversation_history', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function conversationHistory(int $id, MessageRepository $messageRepository): Response
    {
        $conversation = $this->conversationRepository->find($id);

        if (!$conversation) {
            throw $this->createNotFoundException('Conversation introuvable.');
        }

        return $this->render('admin/conversation_history.html.twig', [
            'conversation' => $conversation,
            'messages' => $messageRepository->findAllByConversation($conversation),
        ]);
    }

    /**
     * Process report moderation decision (block or no-block)
     */
    #[Route('/reports/{id}/decide', name: 'app_admin_reports_decide', methods: ['POST'])]
    public function reportsDecide(int $id, Request $request): Response
    {
        $report = $this->signalementRepository->find($id);

        if (!$report || $report->getStatut() !== Signalement::STATUT_EN_ATTENTE) {
            $this->addFlash('error', 'Signalement non trouve ou deja traite.');
            return $this->redirectToRoute('app_admin_reports');
        }

        if (!$this->isCsrfTokenValid('report_decide_' . $report->getId(), (string) $request->request->get('_csrf_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        $decision = (string) $request->request->get('decision');
        $reason = trim((string) $request->request->get('reason', ''));

        if ($reason === '') {
            $this->addFlash('error', 'Le motif est obligatoire.');
            return $this->redirectToRoute('app_admin_reports_detail', ['id' => $report->getId()]);
        }

        $moderator = $this->getUser();
        if (!$moderator instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        $targetUser = null;
        if ($report->getTypeCible() === Signalement::TYPE_PROFIL) {
            $targetUser = $this->entityManager->getRepository(Utilisateur::class)->find($report->getIdCible());
        } elseif ($report->getTypeCible() === Signalement::TYPE_CONVERSATION) {
            $conversation = $this->conversationRepository->find($report->getIdCible());
            if ($conversation instanceof Conversation) {
                $targetUser = $conversation->getUtilisateur1()->getId() === $report->getUtilisateurSignalant()->getId()
                    ? $conversation->getUtilisateur2()
                    : $conversation->getUtilisateur1();
            }
        }

        if ($decision === 'block') {
            $report->traiter($moderator, Signalement::STATUT_TRAITE_BLOQUE, $reason);

            if ($targetUser instanceof Utilisateur) {
                $targetUser->setStatutCompte(Utilisateur::STATUT_BLOQUE);
                $targetUser->setForceLogoutAt(new \DateTimeImmutable());
                $this->notificationManager->notify(
                    $targetUser,
                    NotificationManager::TYPE_ADMIN,
                    'Votre compte a ete bloque suite a un signalement. Motif: ' . $reason
                );

                // Envoyer un email à l'utilisateur bloqué
                $blockEmail = (new TemplatedEmail())
                    ->from($this->fromEmail)
                    ->to($targetUser->getEmail())
                    ->subject('Cupido - Votre compte a été suspendu')
                    ->htmlTemplate('emails/moderation/blocked.html.twig')
                    ->context([
                        'user'            => $targetUser,
                        'reason'          => $reason,
                        'moderator_email' => 'moderateur@ohmycupido.tech',
                    ]);
                $this->mailer->send($blockEmail);
            }

            $this->addFlash('success', 'Signalement traite: blocage applique.');
        } elseif ($decision === 'no_block') {
            $report->traiter($moderator, Signalement::STATUT_TRAITE_NON_BLOQUE, $reason);

            $this->notificationManager->notify(
                $report->getUtilisateurSignalant(),
                NotificationManager::TYPE_ADMIN,
                'Votre signalement a ete traite sans blocage. Motif: ' . $reason
            );

            $this->addFlash('success', 'Signalement traite: non-blocage applique.');
        } else {
            $this->addFlash('error', 'Decision invalide.');
            return $this->redirectToRoute('app_admin_reports_detail', ['id' => $report->getId()]);
        }

        $this->entityManager->flush();

        return $this->redirectToRoute('app_admin_reports');
    }

    /**
     * View single document for verification
     */
    #[Route('/verification/{id}', name: 'app_admin_verification_detail')]
    public function verificationDetail(int $id): Response {
        $document = $this->documentIdentiteRepository->find($id);

        if (!$document || $document->getStatutVerification() !== DocumentIdentite::STATUT_EN_ATTENTE) {
            $this->addFlash('error', 'Document non trouvé ou déjà traité.');
            return $this->redirectToRoute('app_admin_verification');
        }

        // Possible Rrejection reasons
        $rejectionReasons = [
            'Document illisible ou de mauvaise qualité',
            'Document expiré',
            'Document non conforme',
            'Suspicion de falsification',
            'Autre (préciser dans le commentaire)',
        ];

        return $this->render('admin/verification_detail.html.twig', [
            'document'         => $document,
            'rejectionReasons' => $rejectionReasons,
        ]);
    }

    /**
     * Process verification decision (approve or reject)
     */
    #[Route('/verification/{id}/decide', name: 'app_admin_verification_decide', methods: ['POST'])]
    public function verificationDecide(int $id, Request $request): Response
    {
        $document = $this->documentIdentiteRepository->find($id);

        if (!$document || $document->getStatutVerification() !== DocumentIdentite::STATUT_EN_ATTENTE) {
            $this->addFlash('error', 'Document non trouvé ou déjà traité.');
            return $this->redirectToRoute('app_admin_verification');
        }

        $decision = (string) $request->request->get('decision');
        $reason   = (string) $request->request->get('reason', '');
        $comment  = (string) $request->request->get('comment', '');

        // Combine reason and comment
        $fullComment = trim($reason);
        if (!empty($comment)) {
            $fullComment .= (!empty($fullComment) ? ' - ' : '') . trim($comment);
        }

        $moderator = $this->getUser();
        if (!$moderator instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        $user = $document->getUtilisateur();

        // Prépare l'email (on l'enverra après flush)
        $email = null;

        if ($decision === 'approve') {
            $document->decider($moderator, DocumentIdentite::STATUT_VALIDE, $fullComment ?: null);

            // Update user status to active
            if ($user->getStatutCompte() === Utilisateur::STATUT_EN_ATTENTE_VALIDATION) {
                $user->setStatutCompte(Utilisateur::STATUT_ACTIF);
            }

            // 1) Supprimer le document d'identité (sensible) + fichier
            $this->deleteIdentityFileIfExists($document->getPhotoDocument());
            $this->entityManager->remove($document);

            $this->addFlash('success', 'Document approuvé avec succès.');

            $email = new TemplatedEmail()
                ->from($this->fromEmail)
                ->to($user->getEmail())
                ->subject('Cupido - Inscription validée')
                ->htmlTemplate('emails/moderation/approved.html.twig')
                ->context([
                    'user' => $user,
                    'comment' => $fullComment ?: null,
                ]);
        } elseif ($decision === 'reject') {
            $document->decider($moderator, DocumentIdentite::STATUT_REFUSE, $fullComment ?: null);

            // Update user status to active
            $user->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_DOC);

            $this->entityManager->persist($user);

            // 1) Supprimer le document d'identité (sensible) + fichier
            $this->deleteIdentityFileIfExists($document->getPhotoDocument());
            $this->entityManager->remove($document);

            $this->addFlash('success', 'Document refusé. L\'utilisateur a été notifié.');

            $email = new TemplatedEmail()
                ->from($this->fromEmail)
                ->to($user->getEmail())
                ->subject('Cupido - Inscription refusée')
                ->htmlTemplate('emails/moderation/rejected.html.twig')
                ->context([
                    'user' => $user,
                    'reason' => $reason ?: 'Document refusé',
                    'message' => $comment,
                ]);

        } else {
            $this->addFlash('error', 'Décision invalide.');
            return $this->redirectToRoute('app_admin_verification_detail', ['id' => $id]);
        }

        // 1) On enregistre en base d'abord
        $this->entityManager->flush();

        // 2) Puis on envoie l'email (si préparé)
        if ($email !== null) {
            $this->mailer->send($email);
        }

        return $this->redirectToRoute('app_admin_verification');
    }


    /**
     * Serve document file (image or PDF) securely to moderators
     */
    #[Route('/document/{id}/file', name: 'app_admin_document_file')]
    public function documentFile(int $id): Response {
        $document = $this->documentIdentiteRepository->find($id);

        if (!$document) {
            throw $this->createNotFoundException('Document non trouvé.');
        }

        $signedUrl = $this->mediaStorage->createIdentityDocumentAccessUrl($document->getPhotoDocument());
        if (is_string($signedUrl) && $signedUrl !== '') {
            return $this->redirect($signedUrl);
        }

        $filePath = $this->mediaStorage->getIdentityDocumentFilesystemPath($document->getPhotoDocument());

        if (!$filePath || !file_exists($filePath)) {
            throw $this->createNotFoundException('Fichier non trouvé.');
        }

        $mimeType = mime_content_type($filePath);
        $response = new Response(file_get_contents($filePath));
        $response->headers->set('Content-Type', $mimeType);
        $response->headers->set('Content-Disposition', 'inline; filename="' . basename($filePath) . '"');

        return $response;
    }

    private function deleteIdentityFileIfExists(string $filename): void {
        $this->mediaStorage->deleteIdentityDocument($filename);
    }


    #[Route('/signalements', name: 'admin_signalements')]
    public function signalements(EntityManagerInterface $em): Response
    {
        return $this->redirectToRoute('app_admin_reports');
    }

    #[Route('/block/{id}', name: 'admin_block_user', methods: ['POST'])]
    public function blockUser(int $id, EntityManagerInterface $em): Response
    {
        return $this->redirectToRoute('app_admin_reports');
    }

    #[Route('/signalement/{id}/traiter', name: 'admin_traiter_signalement', methods: ['POST'])]
    public function traiter(int $id, EntityManagerInterface $em): Response
    {
        return $this->redirectToRoute('app_admin_reports');
    }

    #[Route('/utilisateurs', name: 'admin_utilisateurs')]
    public function utilisateurs(Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $statut = $request->query->get('statut');

        $utilisateurs = $utilisateurRepository->findByStatutCompte($statut);

        $statuts = [
            'EN_ATTENTE_DOC',
            'EN_ATTENTE_VALIDATION',
            'ACTIF',
            'BLOQUE',
            'SUPPRIME',
        ];

        return $this->render('admin/utilisateurs.html.twig', [
            'utilisateurs' => $utilisateurs,
            'statutSelectionne' => $statut,
            'statuts' => $statuts,
        ]);
    }

    #[Route('/utilisateurs/{id}', name: 'admin_utilisateur_detail', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function utilisateurDetail(int $id, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        return $this->render('admin/utilisateur_detail.html.twig', [
            'utilisateur' => $utilisateur,
        ]);
    }

    #[Route('/utilisateurs/{id}/desactiver', name: 'admin_utilisateur_desactiver', methods: ['POST'])]
    public function desactiverUtilisateur(int $id, Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        if (!$this->isCsrfTokenValid('desactiver_utilisateur_' . $utilisateur->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if ($utilisateur->getRoleMetier() === Utilisateur::ROLE_MODERATEUR) {
            $this->addFlash('error', 'Impossible de désactiver un modérateur.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'ACTIF']);
        }

        $motif = trim((string) $request->request->get('motif', 'Violation des conditions d\'utilisation'));
        if ($motif === '') {
            $motif = 'Violation des conditions d\'utilisation';
        }

        $utilisateur->setStatutCompte(Utilisateur::STATUT_BLOQUE);
        $utilisateur->setForceLogoutAt(new \DateTimeImmutable());

        $this->entityManager->flush();

        // Envoyer un email à l'utilisateur bloqué
        $blockEmail = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($utilisateur->getEmail())
            ->subject('Cupido - Votre compte a été suspendu')
            ->htmlTemplate('emails/moderation/blocked.html.twig')
            ->context([
                'user'            => $utilisateur,
                'reason'          => $motif,
                'moderator_email' => 'moderateur@ohmycupido.tech',
            ]);
        $this->mailer->send($blockEmail);

        $this->addFlash('success', 'Le compte a bien été désactivé.');

        return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'ACTIF']);
    }

    #[Route('/utilisateurs/{id}/debloquer', name: 'admin_utilisateur_debloquer', methods: ['POST'])]
    public function debloquerUtilisateur(int $id, Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        if (!$this->isCsrfTokenValid('debloquer_utilisateur_' . $utilisateur->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if ($utilisateur->getRoleMetier() === Utilisateur::ROLE_MODERATEUR) {
            $this->addFlash('error', 'Impossible de modifier le statut d’un modérateur.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'BLOQUE']);
        }

        $utilisateur->setStatutCompte(Utilisateur::STATUT_ACTIF);
        $utilisateur->setForceLogoutAt(null);

        $this->entityManager->flush();

        // Envoyer un email à l'utilisateur débloqué
        $unblockEmail = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($utilisateur->getEmail())
            ->subject('Cupido - Votre compte a été débloqué')
            ->htmlTemplate('emails/moderation/unblocked.html.twig')
            ->context([
                'user'            => $utilisateur,
                'moderator_email' => 'moderateur@ohmycupido.tech',
            ]);
        $this->mailer->send($unblockEmail);

        $this->addFlash('success', 'Le compte a bien été débloqué.');

        return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'BLOQUE']);
    }

    #[Route('/utilisateurs/{id}/valider', name: 'admin_utilisateur_valider', methods: ['POST'])]
    public function validerUtilisateur(int $id, Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        if (!$this->isCsrfTokenValid('valider_utilisateur_' . $utilisateur->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if ($utilisateur->getRoleMetier() === Utilisateur::ROLE_MODERATEUR) {
            $this->addFlash('error', 'Impossible de modifier ce compte.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_VALIDATION']);
        }

        $utilisateur->setStatutCompte(Utilisateur::STATUT_ACTIF);

        $this->entityManager->flush();

        $this->addFlash('success', 'Le compte a bien été validé.');

        return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_VALIDATION']);
    }

    #[Route('/utilisateurs/{id}/rejeter', name: 'admin_utilisateur_rejeter', methods: ['POST'])]
    public function rejeterUtilisateur(int $id, Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        if (!$this->isCsrfTokenValid('rejeter_utilisateur_' . $utilisateur->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if ($utilisateur->getRoleMetier() === Utilisateur::ROLE_MODERATEUR) {
            $this->addFlash('error', 'Impossible de modifier ce compte.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_VALIDATION']);
        }

        $utilisateur->setStatutCompte(Utilisateur::STATUT_SUPPRIME);

        $this->entityManager->flush();

        $this->addFlash('success', 'Le compte a bien été rejeté.');

        return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_VALIDATION']);
    }

    #[Route('/utilisateurs/{id}/remettre', name: 'admin_utilisateur_remettre', methods: ['POST'])]
    public function remettreUtilisateur(int $id, Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        if (!$this->isCsrfTokenValid('remettre_utilisateur_' . $utilisateur->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if ($utilisateur->getRoleMetier() === Utilisateur::ROLE_MODERATEUR) {
            $this->addFlash('error', 'Impossible de modifier ce compte.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'SUPPRIME']);
        }

        $utilisateur->setStatutCompte(Utilisateur::STATUT_ACTIF);
        $utilisateur->setForceLogoutAt(null);

        $this->entityManager->flush();

        $this->addFlash('success', 'Le compte a bien été réactivé.');

        return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'SUPPRIME']);
    }

    #[Route('/utilisateurs/{id}/valider-doc', name: 'admin_utilisateur_valider_doc', methods: ['POST'])]
    public function validerDocumentUtilisateur(int $id, Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        if (!$this->isCsrfTokenValid('valider_doc_utilisateur_' . $utilisateur->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if ($utilisateur->getRoleMetier() === Utilisateur::ROLE_MODERATEUR) {
            $this->addFlash('error', 'Impossible de modifier ce compte.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_DOC']);
        }

        $document = $this->documentIdentiteRepository->findOneBy([
            'utilisateur' => $utilisateur,
            'statutVerification' => DocumentIdentite::STATUT_EN_ATTENTE,
        ]);

        if (!$document) {
            $this->addFlash('error', 'Aucun document en attente trouvé pour cet utilisateur.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_DOC']);
        }

        $moderator = $this->getUser();
        if (!$moderator instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        $document->decider($moderator, DocumentIdentite::STATUT_VALIDE, null);
        $utilisateur->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_VALIDATION);

        $this->deleteIdentityFileIfExists($document->getPhotoDocument());
        $this->entityManager->remove($document);
        $this->entityManager->flush();

        $this->addFlash('success', 'Le document a bien été validé. Le compte passe en attente de validation.');

        return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_DOC']);
    }

    #[Route('/utilisateurs/{id}/rejeter-doc', name: 'admin_utilisateur_rejeter_doc', methods: ['POST'])]
    public function rejeterDocumentUtilisateur(int $id, Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $utilisateur = $utilisateurRepository->find($id);

        if (!$utilisateur) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        if (!$this->isCsrfTokenValid('rejeter_doc_utilisateur_' . $utilisateur->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        if ($utilisateur->getRoleMetier() === Utilisateur::ROLE_MODERATEUR) {
            $this->addFlash('error', 'Impossible de modifier ce compte.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_DOC']);
        }

        $document = $this->documentIdentiteRepository->findOneBy([
            'utilisateur' => $utilisateur,
            'statutVerification' => DocumentIdentite::STATUT_EN_ATTENTE,
        ]);

        if (!$document) {
            $this->addFlash('error', 'Aucun document en attente trouvé pour cet utilisateur.');
            return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_DOC']);
        }

        $moderator = $this->getUser();
        if (!$moderator instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        $document->decider($moderator, DocumentIdentite::STATUT_REFUSE, null);

        $utilisateur->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_DOC);

        $this->deleteIdentityFileIfExists($document->getPhotoDocument());
        $this->entityManager->remove($document);
        $this->entityManager->flush();

        $this->addFlash('success', 'Le document a bien été rejeté.');

        return $this->redirectToRoute('admin_utilisateurs', ['statut' => 'EN_ATTENTE_DOC']);
    }
}
