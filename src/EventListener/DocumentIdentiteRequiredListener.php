<?php

namespace App\EventListener;

use App\Entity\Utilisateur;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 8)]
final class DocumentIdentiteRequiredListener
{
    private const ALLOWED_ROUTES = [
        // Routes pour les utilisateurs EN_ATTENTE_DOC
        'app_register_identity',  // Page de transmission du document
        'app_logout',             // Logout
        'app_home_page',          // Page d'accueil (pour afficher un message)

        // Routes publiques (avant authentification)
        'app_sign_in',            // Sign in
        'app_register',           // Registration
        'app_reset_password_index',
        'app_reset_password_request',
        'app_reset_password_verify',
        'app_reset_password_reset',
        'app_reset_password_resend',
        'app_reset_password_success',

        // Routes de debug/dev
        'dev_notify_test',

        // Routes du profiler (dev)
        '_profiler_home',
        '_profiler_search',
        '_profiler_search_bar',
        '_profiler_phpinfo',
        '_profiler_xdebug',
        '_profiler_font',
        '_profiler_search_results',
        '_profiler_open_file',
        '_profiler',
        '_profiler_router',
        '_profiler_exception',
        '_profiler_exception_css',
        '_wdt_stylesheet',
        '_wdt',
    ];

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly RouterInterface $router,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $token = $this->tokenStorage->getToken();
        if (!$token) {
            return;
        }

        $user = $token->getUser();
        if (!$user instanceof Utilisateur) {
            return;
        }

        // Si l'utilisateur a le statut EN_ATTENTE_DOC et accède à une page interdite
        if ($user->getStatutCompte() === Utilisateur::STATUT_EN_ATTENTE_DOC) {
            $currentRoute = $event->getRequest()->attributes->get('_route');

            // Autoriser l'accès aux routes spécifiques
            if (!in_array($currentRoute, self::ALLOWED_ROUTES, true)) {
                // Rediriger vers la page de transmission du document
                $url = $this->router->generate('app_register_identity');
                $event->setResponse(new RedirectResponse($url));
            }
        }
    }
}

