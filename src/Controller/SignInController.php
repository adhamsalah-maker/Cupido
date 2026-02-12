<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use App\Entity\Utilisateur;

final class SignInController extends AbstractController {
    /**
     * Display login form
     */
    #[Route('/signin', name: 'app_sign_in')]
    public function index(AuthenticationUtils $authenticationUtils): Response {

        $user = $this->getUser();
        // If user is already authenticated, redirect according to role
        if ($user instanceof Utilisateur) {
            if (in_array('ROLE_MODERATEUR', $user->getRoles(), true)) {
                return $this->redirectToRoute('app_admin_dashboard');
            }

            return $this->redirectToRoute('app_dashboard');
        }

        // Get the login error if there is
        $error = $authenticationUtils->getLastAuthenticationError();


        return $this->render('sign_in/index.html.twig', [
            'error' => $error,
        ]);
    }

    /**
     * Logout route
     */
    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('Cette méthode peut rester vide : Symfony intercepte le logout.');
    }
}
