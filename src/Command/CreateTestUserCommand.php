<?php

namespace App\Command;

use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-test-user',
    description: 'Crée un utilisateur de test',
)]
class CreateTestUserCommand extends Command {
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void {}

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $io = new SymfonyStyle($input, $output);

        // Vérifier qu'on est en environnement dev
        if ($_ENV['APP_ENV'] !== 'dev') {
            $io->error('Cette commande n\'est disponible qu\'en environnement DEV.');
            return Command::FAILURE;
        }

        $io->title('Création d\'un utilisateur de test');

        // Générer un pseudo par défaut avec des caractères aléatoires
        $randomChars = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 6);
        $defaultUsername = 'test-' . $randomChars;

        // Demander le pseudo
        $username = $io->ask('Pseudo', $defaultUsername);

        // Vérifier si l'utilisateur existe déjà
        $existingUser = $this->entityManager->getRepository(Utilisateur::class)->findOneBy(['pseudo' => $username]);

        if ($existingUser) {
            $io->error("L'utilisateur '{$username}' existe déjà.");
            return Command::FAILURE;
        }

        // Email automatique basé sur le pseudo
        $email = $username . '@gmail.com';

        // Demander l'âge
        $age = (int) $io->ask('Âge', '23');

        // Demander le genre
        $genre = $io->choice('Genre', ['HOMME', 'FEMME'], 'HOMME');

        // Demander le rôle
        $role = $io->choice('Rôle', ['utilisateur', 'admin'], 'utilisateur');

        // Demander le statut
        $status = $io->choice('Statut', ['actif', 'inactif'], 'actif');

        // Créer l'utilisateur
        $user = new Utilisateur();
        $user->setPseudo($username);
        $user->setEmail($email);
        $user->setAge($age);
        $user->setGenre($genre);

        // Mot de passe par défaut: "Test123!"
        $hashedPassword = $this->passwordHasher->hashPassword($user, 'Test123!');
        $user->setMotDePasse($hashedPassword);

        // Définir le rôle
        if ($role === 'admin') {
            $user->setRoleMetier(Utilisateur::ROLE_MODERATEUR);
        }

        // Définir le statut du compte
        if ($status === 'actif') {
            $user->setStatutCompte(Utilisateur::STATUT_ACTIF);
        } else {
            $user->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_DOC);
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $io->success([
            "Utilisateur de test créé avec succès !",
            "Pseudo: {$username}",
            "Email: {$email}",
            "Âge: {$age}",
            "Genre: {$genre}",
            "Mot de passe: Test123!",
            "Rôle: " . ($role === 'admin' ? 'ADMIN (MODERATEUR)' : 'UTILISATEUR'),
            "Statut: " . $user->getStatutCompte(),
        ]);

        return Command::SUCCESS;
    }
}
