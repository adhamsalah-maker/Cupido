<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Form\ParametresCompletType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class ParametresController extends AbstractController
{
    #[Route('/settings', name: 'app_settings', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        /** @var Utilisateur $user */
        $user = $this->getUser();
        $params = $user->getParametres();

        if ($params === null) {
            $params = new ParametresUtilisateur($user);
            $user->setParametres($params);
            $em->persist($params);
            $em->flush();
        }

        $form = $this->createForm(ParametresCompletType::class, $params);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Vos paramètres ont été enregistrés avec succès.');
            return $this->redirectToRoute('app_settings');
        }

        return $this->render('settings/index.html.twig', [
            'form' => $form,
        ]);
    }
}
