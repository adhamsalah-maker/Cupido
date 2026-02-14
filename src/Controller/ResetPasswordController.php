<?php

namespace App\Controller;

use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/reset-password')]
final class ResetPasswordController extends AbstractController {
    private const OTP_EXPIRY_SECONDS = 900; // 15 minutes

    public function __construct(
        private readonly string $fromEmail, // from services.yaml
    ) {}

    /**
     * Display password reset request form
     */
    #[Route('/', name: 'app_reset_password_index', methods: ['GET'])]
    public function index(): Response {
        // If the user is already logged in, redirect to home page
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home_page');
        }

        return $this->render('reset_password/index.html.twig');
    }

    /**
     * Step 1: Process password reset request
     *
     * TODO: rate limit
     */
    #[Route('/request', name: 'app_reset_password_request', methods: ['POST'])]
    public function request(Request $request, UtilisateurRepository $userRepository, SessionInterface $session, MailerInterface $mailer): Response {
        // Validate CSRF token
        if (!$this->isCsrfTokenValid('reset_password_request', $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Token de sécurité invalide. Veuillez réessayer.');
            return $this->redirectToRoute('app_reset_password_index');
        }

        $email = $request->request->get('email');
        $user  = $userRepository->findOneBy(['email' => $email]);

        // Check if user exists
        if (!$user) {
            $this->addFlash('error', 'Aucun compte associé à cette adresse email.');
            return $this->redirectToRoute('app_reset_password_index');
        }

        // Generate OTP code
        $otpCode = random_int(100000, 999999);
        $this->storeOtpInSession($session, $otpCode, $email);

        // Send OTP code to user's email
        if (!$this->sendOtpEmail($mailer, $email, $otpCode)) {
            $this->addFlash('error', 'Erreur lors de l\'envoi de l\'email');
            return $this->redirectToRoute('app_reset_password_index');
        }

        $this->addFlash('success', sprintf('Code OTP envoyé à %s', $email));
        return $this->redirectToRoute('app_reset_password_verify');
    }

    /**
     * Step 2: Verify OTP code
     */
    #[Route('/verify', name: 'app_reset_password_verify')]
    public function verify(Request $request, SessionInterface $session): Response {
        // Check if OTP code exists in session
        if (!$session->has('reset_password_otp')) {
            $this->addFlash('error', 'Veuillez d\'abord demander un code OTP.');
            return $this->redirectToRoute('app_reset_password_index');
        }

        // Check if OTP has expired
        if ($this->isOtpExpired($session)) {
            $this->clearOtpSession($session);
            $this->addFlash('error', 'Le code OTP a expiré. Veuillez en demander un nouveau.');
            return $this->redirectToRoute('app_reset_password_index');
        }

        // Check if the form is submitted
        if ($request->isMethod('POST')) {
            // Validate CSRF token
            if (!$this->isCsrfTokenValid('verify_otp', $request->request->get('_csrf_token'))) {
                $this->addFlash('error', 'Token de sécurité invalide. Veuillez réessayer.');
                return $this->redirectToRoute('app_reset_password_verify');
            }

            $inputOtp = (string) $request->request->get('otp');
            $sessionOtp = (string) $session->get('reset_password_otp');

            // Check if the input OTP matches the session OTP
            if ($inputOtp === $sessionOtp) {
                $session->set('otp_verified', true);
                return $this->redirectToRoute('app_reset_password_reset');
            }

            $this->addFlash('error', 'Le code OTP est incorrect. Veuillez réessayer.');
            return $this->redirectToRoute('app_reset_password_verify');
        }

        return $this->render('reset_password/verify.html.twig', [
            'email' => $session->get('reset_password_email'),
        ]);
    }

    /**
     * Step 3: Reset password
     */
    #[Route('/reset', name: 'app_reset_password_reset')]
    public function reset(Request $request, SessionInterface $session, UtilisateurRepository $userRepository, EntityManagerInterface $entityManager, UserPasswordHasherInterface $passwordHasher): Response {
        // Check if OTP has been verified
        if (!$session->get('otp_verified')) {
            $this->addFlash('error', 'Veuillez d\'abord vérifier le code OTP.');
            return $this->redirectToRoute('app_reset_password_verify');
        }

        // Check if the form is submitted
        if ($request->isMethod('POST')) {
            // Validate CSRF token
            if (!$this->isCsrfTokenValid('reset_password', $request->request->get('_csrf_token'))) {
                $this->addFlash('error', 'Token de sécurité invalide. Veuillez réessayer.');
                return $this->redirectToRoute('app_reset_password_reset');
            }

            $newPassword     = $request->request->get('new_password');
            $confirmPassword = $request->request->get('confirm_password');

            if (strlen($newPassword) < 8) {
                $this->addFlash('error', 'Le mot de passe doit contenir au moins 8 caractères.');
                return $this->redirectToRoute('app_reset_password_reset');
            }

            if ($newPassword !== $confirmPassword) {
                $this->addFlash('error', 'Les mots de passe ne correspondent pas.');
                return $this->redirectToRoute('app_reset_password_reset');
            }

            $email = $session->get('reset_password_email');
            $user = $userRepository->findOneBy(['email' => $email]);

            // If user exists, update password
            if ($user) {
                $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
                $user->setMotDePasse($hashedPassword);
                $entityManager->flush();

                $this->clearOtpSession($session);
                $this->addFlash('success', 'Mot de passe mis à jour avec succès!');

                return $this->redirectToRoute('app_reset_password_success');
            }
        }

        return $this->render('reset_password/reset.html.twig');
    }

    /**
     * Resend OTP code
     *
     * TODO: rate limit
     */
    #[Route('/resend', name: 'app_reset_password_resend')]
    public function resend(SessionInterface $session, MailerInterface $mailer): Response {
        // Check if OTP code exists in session
        if (!$session->has('reset_password_otp')) {
            $this->addFlash('error', 'Veuillez d\'abord demander un code OTP.');
            return $this->redirectToRoute('app_reset_password_index');
        }

        // Check if OTP has expired
        if ($this->isOtpExpired($session)) {
            $this->clearOtpSession($session);
            $this->addFlash('error', 'Le code OTP a expiré. Veuillez en demander un nouveau.');
            return $this->redirectToRoute('app_reset_password_index');
        }

        // Send OTP code to user's email
        if (!$this->sendOtpEmail($mailer, $session->get('reset_password_email'), $session->get('reset_password_otp'))) {
            $this->addFlash('error', 'Erreur lors de l\'envoi de l\'email');
            return $this->redirectToRoute('app_reset_password_index');
        }

        $this->addFlash('success', sprintf('Code OTP envoyé à %s', $session->get('reset_password_email')));
        return $this->redirectToRoute('app_reset_password_verify');
    }

    /**
     * Success page
     */
    #[Route('/success', name: 'app_reset_password_success')]
    public function success(): Response {
        return $this->render('reset_password/success.html.twig');
    }

    /**
     * Helper methods
     */

    private function storeOtpInSession(SessionInterface $session, int $otpCode, string $email): void {
        $session->set('reset_password_otp', $otpCode);
        $session->set('reset_password_email', $email);
        $session->set('reset_password_expires', time() + self::OTP_EXPIRY_SECONDS);
    }

    /**
     * Send OTP code to user's email
     */
    private function sendOtpEmail(MailerInterface $mailer, string $email, int $otpCode): bool {
        try {
            $emailMessage = (new TemplatedEmail())
                ->from($this->fromEmail)
                ->to($email)
                ->subject('Code OTP - Cupido')
                ->htmlTemplate('emails/reset_password_otp.html.twig')
                ->context([
                    'otpCode' => $otpCode,
                ]);

            $mailer->send($emailMessage);

            return true;
        } catch (\Exception $e) {
            error_log(sprintf('[OTP] Failed to send email to %s: %s', $email, $e->getMessage()));
            return false;
        }
    }

    /**
     * Check if OTP has expired
     */
    private function isOtpExpired(SessionInterface $session): bool {
        return time() > $session->get('reset_password_expires', 0);
    }

    /**
     * Clear OTP session data
     */
    private function clearOtpSession(SessionInterface $session): void {
        $session->remove('reset_password_otp');
        $session->remove('reset_password_email');
        $session->remove('reset_password_expires');
        $session->remove('otp_verified');
    }
}
