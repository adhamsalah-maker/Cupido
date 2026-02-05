<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Service\AccountDeletionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AccountController extends AbstractController
{
    #[Route('/account/delete', name: 'app_account_delete_confirm', methods: ['GET'])]
    public function confirm(): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->render('account/delete.html.twig');
    }

    #[Route('/account/delete', name: 'app_account_delete', methods: ['POST'])]
    public function delete(Request $request, AccountDeletionService $deletionService): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if (!$this->isCsrfTokenValid('account_delete', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_account_delete_confirm');
        }

        $user = $this->getUser();
        if (!$user instanceof Utilisateur) {
            return $this->redirectToRoute('app_sign_in');
        }

        $deletionService->softDeleteUtilisateur($user);

        $this->addFlash('success', 'Votre compte a été supprimé.');

        // Logout immédiat
        return $this->redirectToRoute('app_logout');
    }
}
