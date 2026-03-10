<?php

namespace App\Command;

use App\Entity\CentreInteret;
use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurCentreInteret;
use Doctrine\ORM\EntityManagerInterface;
use Faker\Factory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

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
        $faker = Factory::create('fr_FR');

        $io->title('Création d\'un utilisateur de test');

        $mode = $io->choice('Mode de création', ['Automatique (Faker)', 'Manuel'], 'Automatique (Faker)');

        if ($mode === 'Automatique (Faker)') {
            $genre = $faker->randomElement(['HOMME', 'FEMME']);
            $prenom = ($genre === 'HOMME') ? $faker->firstNameMale() : $faker->firstNameFemale();
            $nom = $faker->lastName();

            $slugger = new AsciiSlugger();
            $cleanPrenom = strtolower($slugger->slug($prenom)->toString());
            $cleanNom = strtolower($slugger->slug($nom)->toString());

            // Supprimer tout ce qui n'est pas une lettre (accents déjà gérés par slugger)
            $cleanPrenom = preg_replace('/[^a-z]/', '', $cleanPrenom);
            $cleanNom = preg_replace('/[^a-z]/', '', $cleanNom);

            $email = $cleanPrenom . '.' . $cleanNom . '@' . $faker->freeEmailDomain();

            $age = $faker->numberBetween(18, 50);
            $description = $faker->realText(200);
            $role = 'utilisateur';
            $status = 'actif';
            $distance = 10;
        } else {
            // Générer un prénom par défaut
            $randomChars = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 4);
            $defaultPrenom = 'User-' . ucfirst($randomChars);

            // Demander le prénom
            $prenom = $io->ask('Prénom', $defaultPrenom);

            // Générer un email automatique
            $slugger = new AsciiSlugger();
            $cleanPrenom = preg_replace('/[^a-z]/', '', strtolower($slugger->slug($prenom)->toString()));
            $defaultEmail = $cleanPrenom . '-' . mt_rand(100, 999) . '@example.com';
            $email = $io->ask('Email', $defaultEmail);

            // Demander l'âge
            $age = (int) $io->ask('Âge', '23');

            // Demander le genre
            $genre = $io->choice('Genre', ['HOMME', 'FEMME', 'NONBINAIRE', 'AUTRE'], 'HOMME');

            // Demander le rôle
            $role = $io->choice('Rôle', ['utilisateur', 'admin'], 'utilisateur');

            // Demander le statut
            $status = $io->choice('Statut', ['actif', 'inactif'], 'actif');

            // Localisation
            $distance = (int) $io->ask('Rayon autour de Nancy (km)', '0');

            $description = "Bonjour ! Je suis nouveau ici et j'ai hâte de faire des rencontres.";
        }

        // Vérifier si l'utilisateur existe déjà
        $existingUser = $this->entityManager->getRepository(Utilisateur::class)->findOneBy(['email' => $email]);

        if ($existingUser) {
            $io->error("L'utilisateur avec l'email '{$email}' existe déjà.");
            return Command::FAILURE;
        }

        // Créer l'utilisateur
        $user = new Utilisateur();
        $user->setPrenom($prenom);
        $user->setEmail($email);
        $user->setGenre($genre);
        $user->setDescription($description);
        $birthYear = (int)date('Y') - $age;
        $user->setDateNaissance(new \DateTimeImmutable("$birthYear-01-01"));

        // Localisation (Nancy par défaut ou alentours)
        $nancyLat = 48.692054;
        $nancyLon = 6.184417;

        if ($distance > 0) {
            $latOffset = mt_rand(-$distance * 1000, $distance * 1000) / 1000 / 111;
            $lonOffset = mt_rand(-$distance * 1000, $distance * 1000) / 1000 / 75;

            $finalLat = $nancyLat + $latOffset;
            $finalLon = $nancyLon + $lonOffset;
        } else {
            $finalLat = $nancyLat;
            $finalLon = $nancyLon;
        }
        $user->setLocation(sprintf('POINT(%F %F)', $finalLon, $finalLat));

        // Mot de passe par défaut: "password"
        $hashedPassword = $this->passwordHasher->hashPassword($user, '12345678');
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

        $parametres = new ParametresUtilisateur($user);
        $user->setParametres($parametres);
        $this->entityManager->persist($parametres);

        // --- AJOUT CENTRES D'INTÉRÊT ALÉATOIRES ---
        $centreInteretRepo = $this->entityManager->getRepository(CentreInteret::class);
        $allInterests = $centreInteretRepo->findAll();

        if (!empty($allInterests)) {
            // Mélanger et prendre entre 3 et 6 intérêts
            shuffle($allInterests);
            $randomInterests = array_slice($allInterests, 0, mt_rand(3, 6));

            foreach ($randomInterests as $interest) {
                $uci = new UtilisateurCentreInteret($user, $interest);
                $this->entityManager->persist($uci);
            }
        }

        $this->entityManager->flush();

        $io->success([
            "Utilisateur de test créé avec succès !",
            "Prénom: {$prenom}",
            "Email: {$email}",
            "Âge: {$age}",
            "Genre: {$genre}",
            "Mot de passe: 12345678",
            "Ville (via API): " . ($user->getVille() ?? 'Nancy (défaut)'),
            "Rôle: " . ($role === 'admin' ? 'ADMIN (MODERATEUR)' : 'UTILISATEUR'),
            "Statut: " . $user->getStatutCompte(),
            "Centres d'intérêt: " . (isset($randomInterests) ? count($randomInterests) : 0) . " ajoutés",
        ]);

        return Command::SUCCESS;
    }
}
