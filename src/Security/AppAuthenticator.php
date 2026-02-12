<?php

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class AppAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const string LOGIN_ROUTE = 'app_sign_in';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    public function authenticate(Request $request): Passport
    {
        $email = $request->getPayload()->getString('email');

        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        return new Passport(
            new UserBadge($email),
            new PasswordCredentials($request->getPayload()->getString('password')),
            [
                new CsrfTokenBadge('authenticate', $request->getPayload()->getString('_csrf_token')),            ]
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $user  = $token->getUser();
        $route = $request->attributes->get('_route');

        // Empêche un modérateur de se connecter via /signin
        if ($user instanceof Utilisateur
            && in_array('ROLE_MODERATEUR', $user->getRoles(), true)
            && $route === 'app_sign_in'
        ) {
            $this->tokenStorage->setToken(null);
            $request->getSession()->getFlashBag()->add(
                'error',
                'Les modérateurs doivent se connecter via l\'interface d\'administration.'
            );

            return new RedirectResponse($this->urlGenerator->generate('app_admin_login'));
        }

        // Empêche un utilisateur "classique" de se connecter via /admin
        if ($user instanceof Utilisateur
            && !in_array('ROLE_MODERATEUR', $user->getRoles(), true)
            && $route === 'app_admin_login'
        ) {
            $this->tokenStorage->setToken(null);
            $request->getSession()->getFlashBag()->add(
                'error',
                'Les utilisateurs doivent se connecter via la page de connexion classique.'
            );

            return new RedirectResponse($this->urlGenerator->generate(self::LOGIN_ROUTE));
        }

        // Si l'utilisateur est un modérateur, on le redirige vers le dashboard admin
        if ($user instanceof Utilisateur && in_array('ROLE_MODERATEUR', $user->getRoles(), true)) {
            return new RedirectResponse($this->urlGenerator->generate('app_admin_dashboard'));
        }

        // Si le compte est en attente de documents, on redirige vers la page d'upload
        if ($user instanceof Utilisateur && $user->getStatutCompte() === Utilisateur::STATUT_EN_ATTENTE_DOC) {
            return new RedirectResponse($this->urlGenerator->generate('app_register_identity'));
        }

        // Si l'utilisateur essayait d'accéder à une page protégée, on le renvoie là-bas
        if ($targetPath = $this->getTargetPath($request->getSession(), $firewallName)) {
            return new RedirectResponse($targetPath);
        }

        // Sinon, on envoie vers la page d'accueil "connectée".
        return new RedirectResponse($this->urlGenerator->generate('app_dashboard'));
    }

    protected function getLoginUrl(Request $request): string
    {
        // Si l'utilisateur essaie d'accéder à une route admin, redirige vers le login admin
        $requestUri = $request->getRequestUri();
        if (str_starts_with($requestUri, '/admin')) {
            return $this->urlGenerator->generate('app_admin_login');
        }

        return $this->urlGenerator->generate(self::LOGIN_ROUTE);
    }
}
