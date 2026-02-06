<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Entity\Notification;
use Symfony\Component\HttpFoundation\Request;

#[IsGranted('ROLE_USER')]
class NotificationController extends AbstractController
{
    #[Route('/notifications', name: 'app_notifications', methods: ['GET'])]
    public function index(NotificationRepository $repo): Response
    {
        /** @var \App\Entity\Utilisateur $user */
        $user = $this->getUser();

        $notifications = $repo->findByUser($user);
        $unreadCount = $repo->countUnreadByUser($user);

        return $this->render('notification/index.html.twig', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }

    #[Route('/notifications/{id}/read', name: 'app_notifications_mark_read', methods: ['POST'])]
    public function markRead(Notification $notification, Request $request, EntityManagerInterface $em): Response
    {
        /** @var \App\Entity\Utilisateur $user */
        $user = $this->getUser();

        // sécurité : empêcher de marquer la notif de quelqu’un d’autre
        if ($notification->getUtilisateur()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('notif_read_' . $notification->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $notification->setLu(true);
        $em->flush();

        return $this->redirectToRoute('app_notifications');
    }

    #[Route('/notifications/{id}/delete', name: 'app_notifications_delete', methods: ['POST'])]
    public function delete(Notification $notification, Request $request, EntityManagerInterface $em): Response
    {
        /** @var \App\Entity\Utilisateur $user */
        $user = $this->getUser();

        if ($notification->getUtilisateur()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('notif_delete_' . $notification->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $notification->delete();
        $em->flush();

        return $this->redirectToRoute('app_notifications');
    }

}
