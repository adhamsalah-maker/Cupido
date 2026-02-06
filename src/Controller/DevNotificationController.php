<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\NotificationManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class DevNotificationController extends AbstractController
{
    #[Route('/dev/notify-test', name: 'dev_notify_test', methods: ['GET'])]
    public function test(NotificationManager $notifier): Response
    {
        // Sécurité : ne pas laisser ça en prod
        if ($this->getParameter('kernel.environment') !== 'dev') {
            throw $this->createNotFoundException();
        }

        /** @var \App\Entity\Utilisateur $user */
        $user = $this->getUser();

        // Test : crée une notif + email si notifEmail=true
        $notifier->notify($user, NotificationManager::TYPE_MESSAGE, 'Test : notification automatique (message).');

        return new Response('OK - notification créée (et email si activé).');
    }
}
