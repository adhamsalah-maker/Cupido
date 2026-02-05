<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\NotificationSettingsType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class NotificationSettingsController extends AbstractController
{
    #[Route('/settings/notifications', name: 'settings_notifications', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        /** @var \App\Entity\Utilisateur $user */
        $user = $this->getUser();
        $params = $user->getParametres(); // doit exister dans Utilisateur (OneToOne)

        if ($params === null) {
            // Normalement ça n'arrive pas car créé à l'inscription,
            // mais on sécurise.
            $this->addFlash('danger', 'Paramètres utilisateur introuvables.');
            return $this->redirectToRoute('home_page');
        }

        $form = $this->createForm(NotificationSettingsType::class, $params);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Paramètres de notifications enregistrés.');
            return $this->redirectToRoute('settings_notifications');
        }

        return $this->render('settings/notifications.html.twig', [
            'form' => $form,
        ]);
    }
}
