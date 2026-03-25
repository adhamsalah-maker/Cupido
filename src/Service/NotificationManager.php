<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Notification;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Pusher\Pusher;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;

class NotificationManager
{
    public const TYPE_MESSAGE = 'MESSAGE';
    public const TYPE_MATCH   = 'MATCH';
    public const TYPE_RECO    = 'RECO';
    public const TYPE_ADMIN   = 'ADMIN';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly Pusher $pusher,
        private readonly string $fromEmail, // injecté via services.yaml
    ) {}

    /**
     * Crée une notification en DB (canal=app) + envoie un email si autorisé.
     */
    public function notify(Utilisateur $to, string $type, string $contenu): void
    {
        if (!$this->isTypeEnabledForUser($to, $type)) {
            return;
        }

        $notif = new Notification($to, $type, $contenu, 'app');
        $this->em->persist($notif);
        $this->em->flush();

        try {
            $this->pusher->trigger(
                'private-user.' . $to->getId(),
                'new-notification',
                [
                    'id'         => $notif->getId(),
                    'type'       => $notif->getTypeNotification(),
                    'content'    => $notif->getContenu(),
                    'created_at' => $notif->getDateCreation()->format('d/m/Y H:i'),
                    'user_id'    => $to->getId(),
                ]
            );
        } catch (\Throwable $e) {
            // Ignore les erreurs Pusher en local
        }

        // 3) Email si activé
        if ($this->isEmailEnabledForUser($to, $type)) {
            $this->sendEmail($to, $type, $contenu);

            // Optionnel : garder une trace qu’un email a été envoyé
            // (si vous voulez éviter spam ou pour debug)
            // $emailNotif = new Notification($to, $type, $contenu, 'email');
            // $this->em->persist($emailNotif);
            // $this->em->flush();
        }
    }

    private function isTypeEnabledForUser(Utilisateur $to, string $type): bool
    {
        $params = $to->getParametres();
        if ($params === null) {
            return true; // fallback : si pas de paramètres, on autorise
        }

        return match ($type) {
            self::TYPE_MESSAGE => $params->isNotifMessages(),
            self::TYPE_MATCH   => $params->isNotifMatchs(),
            self::TYPE_RECO    => $params->isNotifProfilsRecommandes(),
            self::TYPE_ADMIN   => true, // alertes système: on laisse toujours
            default            => true,
        };
    }

    private function isEmailEnabledForUser(Utilisateur $to, string $type): bool
    {
        $params = $to->getParametres();
        if ($params === null) {
            return false;
        }

        // Ton cahier des charges demande un mode email.
        // Ici on utilise un switch global "notifEmail"
        // + on vérifie que le type est actif.
        return $params->isNotifEmail() && $this->isTypeEnabledForUser($to, $type);
    }

    private function sendEmail(Utilisateur $to, string $type, string $contenu): void
    {
        $subject = match ($type) {
            self::TYPE_MESSAGE => 'Cupido - Nouveau message',
            self::TYPE_MATCH   => 'Cupido - Nouveau match',
            self::TYPE_RECO    => 'Cupido - Nouveau profil recommandé',
            self::TYPE_ADMIN   => 'Cupido - Information importante',
            default            => 'Cupido - Notification',
        };

        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($to->getEmail())
            ->subject($subject)
            ->htmlTemplate('emails/notification.html.twig')
            ->context([
                'user' => $to,
                'type' => $type,
                'content' => $contenu,
            ]);

        $this->mailer->send($email);
    }
}
