<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Signalement;
use App\Entity\Utilisateur;
use App\Form\SignalementType;
use App\Service\NotificationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class SignalementController extends AbstractController
{
    #[Route('/profil/{id}/signaler', name: 'app_signalement_profil', methods: ['GET', 'POST'])]
    public function signalerProfil(
        int $id,
        Request $request,
        EntityManagerInterface $em,
        NotificationManager $notificationManager
    ): Response {
        /** @var Utilisateur $user */
        $user = $this->getUser();

        $profilSignale = $em->getRepository(Utilisateur::class)->find($id);

        if (!$profilSignale instanceof Utilisateur) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        if ($profilSignale->getId() === $user->getId()) {
            $this->addFlash('error', 'Vous ne pouvez pas vous signaler vous-même.');
            return $this->redirectToRoute('app_discover');
        }

        $form = $this->createForm(SignalementType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $raison = (string) $form->get('raison')->getData();
            $details = trim((string) $form->get('details')->getData());

            $raisonComplete = $raison;
            if ($details !== '') {
                $raisonComplete .= ' - ' . $details;
            }

            $signalement = new Signalement(
                Signalement::TYPE_PROFIL,
                $profilSignale->getId(),
                $user,
                $raisonComplete
            );

            $em->persist($signalement);

            $moderateurs = $em->getRepository(Utilisateur::class)->findBy([
                'roleMetier' => Utilisateur::ROLE_MODERATEUR,
            ]);

            foreach ($moderateurs as $moderateur) {
                if ($moderateur instanceof Utilisateur) {
                    $notificationManager->notify(
                        $moderateur,
                        NotificationManager::TYPE_ADMIN,
                        sprintf(
                            'Nouveau signalement sur le profil de %s par %s.',
                            $profilSignale->getPrenom() ?? 'Utilisateur',
                            $user->getPrenom() ?? 'Utilisateur'
                        )
                    );
                }
            }

            $em->flush();

            $this->addFlash('success', 'Le signalement a bien été transmis aux modérateurs.');
            return $this->redirectToRoute('app_discover');
        }

        return $this->render('signalement/profil.html.twig', [
            'form' => $form->createView(),
            'profilSignale' => $profilSignale,
        ]);
    }
}
