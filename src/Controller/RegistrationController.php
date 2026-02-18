<?php

namespace App\Controller;

use App\Entity\ParametresUtilisateur;
use App\Entity\UtilisateurCentreInteret;
use App\Entity\Utilisateur;
use App\Form\RegistrationFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $userPasswordHasher,
        EntityManagerInterface $entityManager
    ): Response {
        $user = new Utilisateur();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();

            // Encode le mot de passe (jamais stocké en clair)
            $user->setMotDePasse($userPasswordHasher->hashPassword($user, $plainPassword));

            // Sécurise les valeurs côté serveur (ne pas faire confiance au client)
            $user->setRoleMetier(Utilisateur::ROLE_UTILISATEUR);

            // On crée le compte, mais l'inscription n'est pas complète sans document d'identité
            $user->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_DOC);

            // Créer la ligne de paramètres (relation 1–1)
            $parametres = new ParametresUtilisateur($user);
            $user->setParametres($parametres);

             // Gestion de la localisation PostGIS
            $lat = $form->get('latitude')->getData();
            $lon = $form->get('longitude')->getData();

            if ($lat !== null && $lon !== null) {
                $pointWKT = sprintf('POINT(%F %F)', $lon, $lat);
                $user->setLocation($pointWKT);
            }

            // Gestion des centres d'intérêt
            $centres = $form->get('centresInteret')->getData();
            foreach ($centres as $centre) {
                $uci = new UtilisateurCentreInteret($user, $centre);
                $entityManager->persist($uci);
            }

            // Persister les deux entités
            $entityManager->persist($user);
            $entityManager->persist($parametres);
            $entityManager->flush();

            // On stocke l'id en session pour enchainer avec l'étape "document d'identité"
            $request->getSession()->set('registration_user_id', $user->getId());

            // IMPORTANT : on ne connecte pas automatiquement l'utilisateur tant que le compte n'est pas validé
            return $this->redirectToRoute('app_register_identity');
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form,
        ]);
    }
}
