<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SignInController extends AbstractController {
    #[Route('/signin', name: 'app_sign_in')]
    /**
     * Display login form
     *
     * @Route("/login", name="app_signin")
     */
    public function index(AuthenticationUtils $authenticationUtils): Response {

        // If user is already authenticated, redirect to dashboard
        if ($this->getUser()) {
//            TODO: uncomment after crearting the dashboard page
//            return $this->redirectToRoute('app_dashboard');
            return $this->redirectToRoute('app_home_page');
        }

        // Get the login error if there is
        $error = $authenticationUtils->getLastAuthenticationError();


        return $this->render('sign_in/index.html.twig', [
            'error' => $error,
        ]);
    }

    /**
     * Logout route
     *
     * @Route("/logout", name="app_logout")
     */
    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('Cette méthode peut rester vide : Symfony intercepte le logout.');
    }
}
