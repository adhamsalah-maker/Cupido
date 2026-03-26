<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class BlockedUserLogoutListener
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route', '');

        // Let auth/public endpoints pass to avoid redirect loops.
        if ($route === 'app_sign_in' || $route === 'app_admin_login' || $route === 'app_logout') {
            return;
        }

        $token = $this->tokenStorage->getToken();
        if ($token === null) {
            return;
        }

        $user = $token->getUser();
        if (!$user instanceof Utilisateur) {
            return;
        }

        if ($user->getStatutCompte() !== Utilisateur::STATUT_BLOQUE) {
            return;
        }

        $this->tokenStorage->setToken(null);

        $session = $this->requestStack->getSession();
        if ($session !== null) {
            $session->invalidate();
        }

        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_sign_in')));
    }
}

