<?php

declare(strict_types=1);

namespace App\Repository\Twig;

use App\Entity\Utilisateur;
use App\Repository\MessageRepository;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class NotificationExtension extends AbstractExtension
{
    public function __construct(
        private readonly NotificationRepository $notificationRepository,
        private readonly MessageRepository      $messageRepository,
        private readonly Security $security,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('unread_notifications_count', [$this, 'unreadNotificationsCount']),
            new TwigFunction('unread_messages_count', [$this, 'unreadMessagesCount']),
        ];
    }

    public function unreadNotificationsCount(): int
    {
        $user = $this->security->getUser();
        if (!$user instanceof Utilisateur) {
            return 0;
        }

        return $this->notificationRepository->countUnreadByUser($user);
    }

    public function unreadMessagesCount(): int
    {
        $user = $this->security->getUser();
        if (!$user instanceof Utilisateur) {
            return 0;
        }

        return $this->messageRepository->countTotalUnreadForUser($user);
    }
}
