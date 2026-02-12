<?php

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class UserStatusChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        // Rien ici pour l'instant
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if (!$user instanceof Utilisateur) {
            return;
        }

        $statut = $user->getStatutCompte();

        if ($statut === Utilisateur::STATUT_EN_ATTENTE_VALIDATION) {
            throw new CustomUserMessageAccountStatusException(
                'Votre compte est en cours de validation par un modérateur.'
            );
        }

        if ($statut === Utilisateur::STATUT_BLOQUE) {
            throw new CustomUserMessageAccountStatusException(
                'Votre compte est bloqué. Veuillez contacter un modérateur.'
            );
        }

        if ($statut === Utilisateur::STATUT_SUPPRIME) {
            throw new CustomUserMessageAccountStatusException(
                'Ce compte a été supprimé.'
            );
        }

        // EN_ATTENTE_DOC :
        // - L'utilisateur peut se connecter et accéder à /register/identity // - Mais il est redirigé vers /register/identity s'il essaie d'accéder à d'autres pages
        // Gerer cette logique dans AppAuthenticator::onAuthenticationSuccess et DocumentIdentiteRequiredListener
    }
}
