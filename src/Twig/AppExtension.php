<?php

namespace App\Twig;

use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    public function __construct(
        private Security $security,
        private NotificationRepository $notificationRepository,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('matches_count', [$this, 'getMatchesCount']),
        ];
    }

    public function getMatchesCount(): int
    {
        $user = $this->security->getUser();

        if (!$user) return 0;

        return $this->notificationRepository->countUnreadMatchesByUser($user);
    }
}
