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

    protected function configure(): void {
        $this
            ->addArgument('username', InputArgument::REQUIRED, 'Nom d\'utilisateur (pseudo)')
            ->addOption('email',     null, InputOption::VALUE_OPTIONAL, 'Email (par défaut: {username}@test.com)')
            ->addOption('age',       null, InputOption::VALUE_OPTIONAL, 'Âge', 25)
            ->addOption('moderator', null, InputOption::VALUE_NONE, 'Créer en tant que modérateur')
            ->addOption('actif',     null, InputOption::VALUE_NONE, 'Compte actif (sinon en attente de document)')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $io = new SymfonyStyle($input, $output);

        // Vérifier qu'on est en environnement dev
        if ($_ENV['APP_ENV'] !== 'dev') {
            $io->error('Cette commande n\'est disponible qu\'en environnement DEV.');
            return Command::FAILURE;
        }

        $username    = $input->getArgument('username');
        $email       = $input->getOption('email') ?: $username . '@test.com';
        $age         = (int) $input->getOption('age');
        $isModerator = $input->getOption('moderator');
        $isActif     = $input->getOption('actif');

        // Vérifier si l'utilisateur existe déjà
        $existingUser = $this->entityManager->getRepository(Utilisateur::class)->findOneBy(['pseudo' => $username]);

        if ($existingUser) {
            $io->error("L'utilisateur '{$username}' existe déjà.");
            return Command::FAILURE;
        }

        // Créer l'utilisateur
        $user = new Utilisateur();
        $user->setPseudo($username);
        $user->setEmail($email);
        $user->setAge($age);

        // Mot de passe par défaut: "test"
        $hashedPassword = $this->passwordHasher->hashPassword($user, 'test');
        $user->setMotDePasse($hashedPassword);

        // Définir le rôle
        if ($isModerator) {
            $user->setRoleMetier(Utilisateur::ROLE_MODERATEUR);
        }

        // Définir le statut du compte
        if ($isActif) {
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
            "Mot de passe: test",
            "Rôle: " . ($isModerator ? 'MODERATEUR' : 'UTILISATEUR'),
            "Statut: " . $user->getStatutCompte(),
        ]);

        return Command::SUCCESS;
    }
}
