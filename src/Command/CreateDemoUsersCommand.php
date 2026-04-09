<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\CentreInteret;
use App\Entity\Like;
use App\Entity\Message;
use App\Entity\DocumentIdentite;
use App\Entity\Notification;
use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurCentreInteret;
use App\Repository\ConversationRepository;
use App\Service\MediaStorage;
use App\Service\NotificationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-demo-users',
    description: 'Génère des comptes de démonstration avec photos de profil et galerie.',
)]
final class CreateDemoUsersCommand extends Command
{
    private const DEMO_EMAIL_PATTERN = 'demo-%@cupido.test';

    /** @var list<string> */
    private const DEFAULT_INTERESTS = [
        'Voyage',
        'Cinema',
        'Cuisine',
        'Photographie',
        'Sport',
        'Lecture',
        'Musique',
        'Randonnee',
        'Jeux',
        'Art',
        'Cafe',
        'Danse',
    ];

    /** @var list<array{name: string, lat: float, lon: float}> */
    private const CITIES = [
        ['name' => 'Nancy', 'lat' => 48.692054, 'lon' => 6.184417],
        ['name' => 'Metz', 'lat' => 49.119308, 'lon' => 6.175715],
        ['name' => 'Strasbourg', 'lat' => 48.573405, 'lon' => 7.752111],
        ['name' => 'Paris', 'lat' => 48.856614, 'lon' => 2.352222],
        ['name' => 'Lyon', 'lat' => 45.764043, 'lon' => 4.835659],
        ['name' => 'Lille', 'lat' => 50.629250, 'lon' => 3.057256],
        ['name' => 'Rennes', 'lat' => 48.117266, 'lon' => -1.677793],
        ['name' => 'Nantes', 'lat' => 47.218371, 'lon' => -1.553621],
        ['name' => 'Bordeaux', 'lat' => 44.837789, 'lon' => -0.579180],
        ['name' => 'Toulouse', 'lat' => 43.604652, 'lon' => 1.444209],
        ['name' => 'Montpellier', 'lat' => 43.610769, 'lon' => 3.876716],
        ['name' => 'Rouen', 'lat' => 49.443232, 'lon' => 1.099971],
    ];

    /** @var list<string> */
    private const FEMALE_NAMES = [
        'Alice', 'Camille', 'Chloe', 'Clara', 'Emma', 'Eva', 'Ines', 'Jade',
        'Lea', 'Lina', 'Lou', 'Lucie', 'Manon', 'Nina', 'Sarah', 'Zoey',
    ];

    /** @var list<string> */
    private const MALE_NAMES = [
        'Adam', 'Alex', 'Arthur', 'Eliot', 'Enzo', 'Gabriel', 'Hugo', 'Jules',
        'Leo', 'Louis', 'Lucas', 'Malo', 'Nathan', 'Noa', 'Theo', 'Tom',
    ];

    /** @var list<string> */
    private const PROFILE_MOODS = [
        'Brunch',
        'Roadtrip',
        'Week-end',
        'Sunset',
        'Cafe',
        'Concert',
        'Musee',
        'Running',
        'Escapade',
        'Terrasse',
    ];

    /** @var list<string> */
    private const MESSAGE_SNIPPETS = [
        'Salut ! J espere que ta journee se passe bien.',
        'Ton profil m a donne envie de t ecrire.',
        'On est clairement sur la meme longueur d onde.',
        'Partant pour un cafe cette semaine ?',
        'Ton coin prefere en ville, c est quoi ?',
        'Team brunch ou balade improvisee ?',
        'J aime bien ton energie, ca change.',
        'Si tu veux on peut continuer ici tranquillement.',
        'Tu aurais une reco de resto a partager ?',
        'Je vote pour une rencontre simple et sans pression.',
    ];

    /** @var list<list<array{0:int,1:int,2:int}>> */
    private const PALETTES = [
        [[17, 24, 39], [59, 130, 246], [236, 72, 153]],
        [[15, 23, 42], [16, 185, 129], [250, 204, 21]],
        [[39, 39, 42], [249, 115, 22], [239, 68, 68]],
        [[30, 41, 59], [168, 85, 247], [34, 197, 94]],
        [[12, 74, 110], [14, 165, 233], [244, 114, 182]],
        [[88, 28, 135], [192, 38, 211], [251, 191, 36]],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly MediaStorage $mediaStorage,
        private readonly ConversationRepository $conversationRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('count', 'c', InputOption::VALUE_REQUIRED, 'Nombre de comptes à créer', '24')
            ->addOption('gallery', 'g', InputOption::VALUE_REQUIRED, 'Nombre maximum de photos de galerie par compte', '3')
            ->addOption('moderators', 'm', InputOption::VALUE_REQUIRED, 'Nombre de modérateurs de démo à créer', '2')
            ->addOption('password', 'p', InputOption::VALUE_REQUIRED, 'Mot de passe commun des comptes de démo', 'demo12345')
            ->addOption('purge', null, InputOption::VALUE_NONE, 'Supprime d’abord les anciens comptes demo-*@cupido.test')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Prévisualise la génération sans écrire en base ni envoyer d’images')
            ->addOption('without-activity', null, InputOption::VALUE_NONE, 'Crée uniquement les profils, sans likes, matchs ni conversations.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $count = max(1, (int) $input->getOption('count'));
        $galleryMax = max(0, min(6, (int) $input->getOption('gallery')));
        $moderatorCount = max(0, (int) $input->getOption('moderators'));
        $password = (string) $input->getOption('password');
        $purge = (bool) $input->getOption('purge');
        $dryRun = (bool) $input->getOption('dry-run');
        $withActivity = !(bool) $input->getOption('without-activity');

        if (!$dryRun && !extension_loaded('gd')) {
            $io->error('L’extension GD est nécessaire pour générer les images de démo.');

            return Command::FAILURE;
        }

        $io->title('Génération de comptes de démonstration');
        $io->text(sprintf(
            'Mode: %s | Comptes: %d | Modérateurs: %d | Galerie max: %d | Stockage: %s',
            $dryRun ? 'dry-run' : 'écriture réelle',
            $count,
            $moderatorCount,
            $galleryMax,
            $this->mediaStorage->isRemoteStorageEnabled() ? 'distant' : 'local'
        ));

        if ($purge) {
            if ($dryRun) {
                $io->note('Dry-run: le nettoyage préalable n’est pas exécuté.');
            } else {
                $purged = $this->purgeExistingDemoUsers();
                $io->note(sprintf('%d anciens comptes de démo supprimés.', $purged));
            }
        }

        $interestLabels = $dryRun ? self::DEFAULT_INTERESTS : $this->getInterestLabels();
        $interests = $dryRun ? [] : $this->ensureInterestsExist();
        $rows = [];
        $createdUsers = [];
        $createdModerators = [];

        for ($i = 1; $i <= $count; ++$i) {
            $profile = $this->buildPersona($i, $interestLabels, $galleryMax);

            if ($dryRun) {
                $rows[] = [
                    $profile['email'],
                    $profile['prenom'],
                    (string) $profile['age'],
                    $profile['ville'],
                    (string) (1 + count($profile['galleryLabels'])),
                ];
                continue;
            }

            $user = $this->createUserFromProfile($profile, $password, $interests);
            $this->attachGeneratedPhotos($user, $profile);
            $createdUsers[] = $user;

            $rows[] = [
                $user->getEmail(),
                (string) $user->getPrenom(),
                (string) $user->getAge(),
                (string) $user->getVille(),
                (string) (1 + count($user->getPhotos() ?? [])),
            ];
        }

        for ($i = 1; $i <= $moderatorCount; ++$i) {
            $profile = $this->buildModeratorPersona($i, $interestLabels, min(1, $galleryMax));

            if ($dryRun) {
                continue;
            }

            $moderator = $this->createUserFromProfile($profile, $password, $interests, Utilisateur::ROLE_MODERATEUR);
            $this->attachGeneratedPhotos($moderator, $profile);
            $createdModerators[] = $moderator;
        }

        $activityStats = null;
        if ($withActivity) {
            if ($dryRun) {
                $activityStats = [
                    'matches' => max(0, intdiv($count, 2)),
                    'conversations' => max(0, intdiv($count, 2)),
                    'messages' => max(0, intdiv($count, 2) * 4),
                ];
            } elseif (count($createdUsers) > 1) {
                $activityStats = $this->createDemoActivity($createdUsers);
            }
        }

        $io->section($dryRun ? 'Prévisualisation' : 'Comptes générés');
        $io->table(
            ['Email', 'Prénom', 'Âge', 'Ville', 'Photos'],
            array_slice($rows, 0, min(12, count($rows)))
        );

        if (count($rows) > 12) {
            $io->text(sprintf('... et %d autres comptes.', count($rows) - 12));
        }

        if ($moderatorCount > 0) {
            $io->text($dryRun
                ? sprintf('%d modérateurs de démo seraient aussi créés.', $moderatorCount)
                : sprintf('%d modérateurs de démo créés.', count($createdModerators))
            );
        }

        if ($withActivity && is_array($activityStats)) {
            $io->section($dryRun ? 'Activité prévue' : 'Activité générée');
            $io->listing([
                sprintf('Matchs mutuels: %d', $activityStats['matches'] ?? 0),
                sprintf('Conversations: %d', $activityStats['conversations'] ?? 0),
                sprintf('Messages: %d', $activityStats['messages'] ?? 0),
                sprintf('Likes simples: %d', $activityStats['likes'] ?? 0),
                sprintf('Pass: %d', $activityStats['passes'] ?? 0),
                sprintf('Notifications: %d', $activityStats['notifications'] ?? 0),
            ]);
        }

        $io->success([
            $dryRun
                ? sprintf('%d comptes seraient créés avec le mot de passe commun "%s".', $count, $password)
                : sprintf('%d comptes de démo ont été créés avec le mot de passe commun "%s".', $count, $password),
            $withActivity
                ? 'Chaque compte utilisateur a aussi de l’activité de démo: matchs, conversations et interactions.'
                : 'Aucune activité n’a été générée car --without-activity est activé.',
            'Tu peux relancer la commande avec --purge pour repartir proprement.',
        ]);

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function getInterestLabels(): array
    {
        $labels = array_map(
            static fn (CentreInteret $interest): string => $interest->getNom(),
            $this->entityManager->getRepository(CentreInteret::class)->findAll()
        );

        return $labels !== [] ? $labels : self::DEFAULT_INTERESTS;
    }

    /**
     * @return list<CentreInteret>
     */
    private function ensureInterestsExist(): array
    {
        $repository = $this->entityManager->getRepository(CentreInteret::class);
        $interests = $repository->findAll();

        if ($interests !== []) {
            return $interests;
        }

        foreach (self::DEFAULT_INTERESTS as $label) {
            $interest = new CentreInteret();
            $interest->setNom($label);
            $this->entityManager->persist($interest);
            $interests[] = $interest;
        }

        $this->entityManager->flush();

        return $interests;
    }

    private function purgeExistingDemoUsers(): int
    {
        $users = $this->entityManager->getRepository(Utilisateur::class)
            ->createQueryBuilder('u')
            ->where('u.email LIKE :pattern')
            ->setParameter('pattern', self::DEMO_EMAIL_PATTERN)
            ->getQuery()
            ->getResult();

        $count = 0;

        foreach ($users as $user) {
            if (!$user instanceof Utilisateur) {
                continue;
            }

            foreach ($user->getPhotos() ?? [] as $photo) {
                $this->mediaStorage->deleteProfilePhoto((string) $photo);
            }
            $this->mediaStorage->deleteProfilePhoto($user->getPhotoProfil());

            $document = $this->entityManager->getRepository(DocumentIdentite::class)->findOneBy(['utilisateur' => $user]);
            if ($document instanceof DocumentIdentite) {
                $this->mediaStorage->deleteIdentityDocument($document->getPhotoDocument());
                $this->entityManager->remove($document);
            }

            $this->entityManager->remove($user);
            ++$count;
        }

        $this->entityManager->flush();

        return $count;
    }

    /**
     * @param list<string> $interestLabels
     * @return array{
     *   email: string,
     *   prenom: string,
     *   age: int,
     *   genre: string,
     *   ville: string,
     *   lat: float,
     *   lon: float,
     *   description: string,
     *   interestCount: int,
     *   galleryLabels: list<string>,
     *   palette: list<array{0:int,1:int,2:int}>
     * }
     */
    private function buildPersona(int $index, array $interestLabels, int $galleryMax): array
    {
        $genre = random_int(0, 1) === 0 ? 'HOMME' : 'FEMME';
        $names = $genre === 'HOMME' ? self::MALE_NAMES : self::FEMALE_NAMES;
        $prenom = $names[array_rand($names)];
        $age = random_int(19, 43);
        $city = self::CITIES[array_rand(self::CITIES)];
        $palette = self::PALETTES[array_rand(self::PALETTES)];

        $interestA = $interestLabels[array_rand($interestLabels)];
        $interestB = $interestLabels[array_rand($interestLabels)];
        if ($interestB === $interestA && count($interestLabels) > 1) {
            $interestB = $interestLabels[(array_search($interestA, $interestLabels, true) + 1) % count($interestLabels)];
        }

        $galleryCount = $galleryMax === 0 ? 0 : random_int(max(1, $galleryMax - 1), $galleryMax);
        $galleryLabels = [];
        for ($i = 0; $i < $galleryCount; ++$i) {
            $galleryLabels[] = self::PROFILE_MOODS[array_rand(self::PROFILE_MOODS)];
        }

        $coords = $this->jitterCoordinates($city['lat'], $city['lon']);
        $suffix = bin2hex(random_bytes(2));
        $emailBase = strtolower(preg_replace('/[^a-z]/', '', $prenom) ?: 'demo');

        return [
            'email' => sprintf('demo-%02d-%s-%s@cupido.test', $index, $emailBase, $suffix),
            'prenom' => $prenom,
            'age' => $age,
            'genre' => $genre,
            'ville' => $city['name'],
            'lat' => $coords['lat'],
            'lon' => $coords['lon'],
            'description' => sprintf(
                '%s ans, entre %s et %s. Toujours partant%s pour un cafe, une expo ou une balade improvisee.',
                $age,
                strtolower($interestA),
                strtolower($interestB),
                $genre === 'FEMME' ? 'e' : ''
            ),
            'interestCount' => min(max(2, random_int(2, 5)), max(2, count($interestLabels))),
            'galleryLabels' => $galleryLabels,
            'palette' => $palette,
        ];
    }

    /**
     * @param list<string> $interestLabels
     * @return array{
     *   email: string,
     *   prenom: string,
     *   age: int,
     *   genre: string,
     *   ville: string,
     *   lat: float,
     *   lon: float,
     *   description: string,
     *   interestCount: int,
     *   galleryLabels: list<string>,
     *   palette: list<array{0:int,1:int,2:int}>
     * }
     */
    private function buildModeratorPersona(int $index, array $interestLabels, int $galleryMax): array
    {
        $profile = $this->buildPersona($index + 500, $interestLabels, $galleryMax);
        $profile['email'] = sprintf('demo-moderator-%02d-%s@cupido.test', $index, bin2hex(random_bytes(2)));
        $profile['description'] = 'Compte modérateur de démonstration pour la gestion du back-office.';

        return $profile;
    }

    /**
     * @param array{
     *   email: string,
     *   prenom: string,
     *   age: int,
     *   genre: string,
     *   ville: string,
     *   lat: float,
     *   lon: float,
     *   description: string,
     *   interestCount: int
     * } $profile
     * @param list<CentreInteret> $interests
     */
    private function createUserFromProfile(
        array $profile,
        string $password,
        array $interests,
        string $roleMetier = Utilisateur::ROLE_UTILISATEUR
    ): Utilisateur
    {
        $user = new Utilisateur();
        $user->setPrenom($profile['prenom']);
        $user->setEmail($profile['email']);
        $user->setGenre($profile['genre']);
        $user->setVille($profile['ville']);
        $user->setDescription($profile['description']);
        $user->setDateNaissance((new \DateTimeImmutable())->modify('-' . $profile['age'] . ' years'));
        $user->setLocation(sprintf('POINT(%F %F)', $profile['lon'], $profile['lat']));
        $user->setStatutCompte(Utilisateur::STATUT_ACTIF);
        $user->setRoleMetier($roleMetier);
        $user->setMotDePasse($this->passwordHasher->hashPassword($user, $password));

        $params = new ParametresUtilisateur($user);
        $user->setParametres($params);

        $this->entityManager->persist($user);
        $this->entityManager->persist($params);

        $selectedInterests = $this->pickInterests($interests, $profile['interestCount']);
        foreach ($selectedInterests as $interest) {
            $this->entityManager->persist(new UtilisateurCentreInteret($user, $interest));
        }

        $this->entityManager->flush();

        return $user;
    }

    /**
     * @param list<Utilisateur> $users
     * @return array{matches:int, conversations:int, messages:int, likes:int, passes:int, notifications:int}
     */
    private function createDemoActivity(array $users): array
    {
        $stats = [
            'matches' => 0,
            'conversations' => 0,
            'messages' => 0,
            'likes' => 0,
            'passes' => 0,
            'notifications' => 0,
        ];

        $usedPairs = [];
        $pairings = $this->buildBaseMatchPairs($users);

        foreach ($pairings as [$a, $b]) {
            $this->createMutualMatch($a, $b);
            $usedPairs[$this->pairKey($a, $b)] = true;
            ++$stats['matches'];
            $stats['notifications'] += 2;

            $conversation = $this->conversationRepository->findOrCreate($a, $b, $this->entityManager);
            ++$stats['conversations'];
            $stats['messages'] += $this->seedConversationMessages($conversation, $a, $b);
            ++$stats['notifications'];
        }

        foreach ($users as $user) {
            $extraInteractions = random_int(1, 2);
            for ($i = 0; $i < $extraInteractions; ++$i) {
                $target = $this->pickUnusedPartner($user, $users, $usedPairs);
                if (!$target instanceof Utilisateur) {
                    continue;
                }

                $like = new Like($user, $target);
                $isPass = random_int(0, 99) < 60;
                $like->setType($isPass ? 'PASS' : 'LIKE');
                $like->setEstMatch(false);
                $like->setDateLike($this->randomRecentDate(14));
                $this->entityManager->persist($like);

                $usedPairs[$this->pairKey($user, $target)] = true;
                if ($isPass) {
                    ++$stats['passes'];
                } else {
                    ++$stats['likes'];
                }
            }
        }

        $this->entityManager->flush();

        return $stats;
    }

    /**
     * @param array{
     *   ville: string,
     *   palette: list<array{0:int,1:int,2:int}>,
     *   galleryLabels: list<string>
     * } $profile
     */
    private function attachGeneratedPhotos(Utilisateur $user, array $profile): void
    {
        $profilePath = null;
        $galleryPaths = [];

        try {
            $profilePath = $this->createDemoImage(
                $user->getPrenom() ?? 'Demo',
                sprintf('%d ans • %s', $user->getAge(), $profile['ville']),
                $profile['palette'],
                true,
                'Profil'
            );

            $storedProfile = sprintf('demo-profile-%d-%s.jpg', $user->getId(), bin2hex(random_bytes(3)));
            $this->mediaStorage->uploadProfilePhotoFromPath($profilePath, $storedProfile);
            $user->setPhotoProfil($storedProfile);

            $photos = [];
            foreach ($profile['galleryLabels'] as $index => $label) {
                $galleryPath = $this->createDemoImage(
                    (string) $label,
                    (string) ($user->getPrenom() ?? 'Demo'),
                    $profile['palette'],
                    false,
                    sprintf('Photo %d', $index + 1)
                );
                $galleryPaths[] = $galleryPath;

                $storedGallery = sprintf('demo-gallery-%d-%d-%s.jpg', $user->getId(), $index + 1, bin2hex(random_bytes(3)));
                $this->mediaStorage->uploadProfilePhotoFromPath($galleryPath, $storedGallery);
                $photos[] = $storedGallery;
            }

            $user->setPhotos($photos);
            $this->entityManager->flush();
        } finally {
            $this->cleanupTempFile($profilePath);
            foreach ($galleryPaths as $galleryPath) {
                $this->cleanupTempFile($galleryPath);
            }
        }
    }

    /**
     * @param list<Utilisateur> $users
     * @return list<array{0: Utilisateur, 1: Utilisateur}>
     */
    private function buildBaseMatchPairs(array $users): array
    {
        shuffle($users);
        $pairs = [];
        $count = count($users);

        for ($i = 0; $i + 1 < $count; $i += 2) {
            $pairs[] = [$users[$i], $users[$i + 1]];
        }

        if ($count > 2 && $count % 2 === 1) {
            $pairs[] = [$users[$count - 1], $users[0]];
        }

        return $pairs;
    }

    private function createMutualMatch(Utilisateur $a, Utilisateur $b): void
    {
        $likeAB = new Like($a, $b);
        $likeAB->setType('LIKE');
        $likeAB->setEstMatch(true);
        $likeAB->setDateLike($this->randomRecentDate(10));

        $likeBA = new Like($b, $a);
        $likeBA->setType('LIKE');
        $likeBA->setEstMatch(true);
        $likeBA->setDateLike($this->randomRecentDate(10));

        $this->entityManager->persist($likeAB);
        $this->entityManager->persist($likeBA);
        $this->entityManager->persist(new Notification($a, NotificationManager::TYPE_MATCH, 'Nouveau match avec ' . $b->getPrenom() . '.', 'app'));
        $this->entityManager->persist(new Notification($b, NotificationManager::TYPE_MATCH, 'Nouveau match avec ' . $a->getPrenom() . '.', 'app'));
    }

    private function seedConversationMessages(\App\Entity\Conversation $conversation, Utilisateur $a, Utilisateur $b): int
    {
        $messageCount = random_int(2, 6);
        $starter = random_int(0, 1) === 0 ? $a : $b;
        $other = $starter === $a ? $b : $a;
        $baseDate = $this->randomRecentDate(7);

        for ($i = 0; $i < $messageCount; ++$i) {
            $author = $i % 2 === 0 ? $starter : $other;
            $message = new Message($conversation, $author, $this->randomMessageContent($author));
            $this->forceMessageDate($message, $baseDate->modify('+' . ($i * 17) . ' minutes'));

            if ($i < $messageCount - 1) {
                $message->marquerCommeLu();
            }

            $this->entityManager->persist($message);
        }

        $receiver = (($messageCount - 1) % 2 === 0) ? $other : $starter;
        $sender = $receiver === $a ? $b : $a;
        $this->entityManager->persist(new Notification(
            $receiver,
            NotificationManager::TYPE_MESSAGE,
            'Nouveau message de ' . $sender->getPrenom() . '.',
            'app'
        ));

        return $messageCount;
    }

    /**
     * @param list<Utilisateur> $users
     * @param array<string, bool> $usedPairs
     */
    private function pickUnusedPartner(Utilisateur $user, array $users, array $usedPairs): ?Utilisateur
    {
        shuffle($users);

        foreach ($users as $candidate) {
            if ($candidate->getId() === $user->getId()) {
                continue;
            }

            if (isset($usedPairs[$this->pairKey($user, $candidate)])) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    private function pairKey(Utilisateur $a, Utilisateur $b): string
    {
        $ids = [$a->getId(), $b->getId()];
        sort($ids);

        return $ids[0] . ':' . $ids[1];
    }

    private function randomRecentDate(int $maxDaysBack): \DateTimeImmutable
    {
        $days = random_int(0, max(0, $maxDaysBack));
        $hours = random_int(0, 23);
        $minutes = random_int(0, 59);

        return (new \DateTimeImmutable())
            ->modify('-' . $days . ' days')
            ->modify('-' . $hours . ' hours')
            ->modify('-' . $minutes . ' minutes');
    }

    private function randomMessageContent(Utilisateur $author): string
    {
        $snippet = self::MESSAGE_SNIPPETS[array_rand(self::MESSAGE_SNIPPETS)];

        return sprintf('%s %s', $author->getPrenom(), $snippet);
    }

    private function forceMessageDate(Message $message, \DateTimeImmutable $date): void
    {
        $property = new \ReflectionProperty(Message::class, 'dateEnvoi');
        $property->setValue($message, $date);
    }

    /**
     * @param list<CentreInteret> $interests
     * @return list<CentreInteret>
     */
    private function pickInterests(array $interests, int $count): array
    {
        shuffle($interests);

        return array_slice($interests, 0, max(1, min($count, count($interests))));
    }

    /**
     * @param list<array{0:int,1:int,2:int}> $palette
     */
    private function createDemoImage(
        string $title,
        string $subtitle,
        array $palette,
        bool $portrait,
        string $badge
    ): string {
        $width = $portrait ? 900 : 1200;
        $height = $portrait ? 1200 : 900;

        $tmp = tempnam(sys_get_temp_dir(), 'cupido-demo-');
        if ($tmp === false) {
            throw new \RuntimeException('Impossible de créer un fichier temporaire pour l’image de démo.');
        }

        @unlink($tmp);
        $path = $tmp . '.jpg';

        $image = imagecreatetruecolor($width, $height);
        if ($image === false) {
            throw new \RuntimeException('Impossible de générer une image de démo.');
        }

        imageantialias($image, true);

        $top = imagecolorallocate($image, $palette[0][0], $palette[0][1], $palette[0][2]);
        $middle = imagecolorallocate($image, $palette[1][0], $palette[1][1], $palette[1][2]);
        $accent = imagecolorallocate($image, $palette[2][0], $palette[2][1], $palette[2][2]);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 17, 24, 39);
        $mist = imagecolorallocate($image, 229, 231, 235);

        for ($y = 0; $y < $height; ++$y) {
            $ratio = $height > 1 ? $y / ($height - 1) : 0.0;
            $r = (int) round($palette[0][0] + (($palette[1][0] - $palette[0][0]) * $ratio));
            $g = (int) round($palette[0][1] + (($palette[1][1] - $palette[0][1]) * $ratio));
            $b = (int) round($palette[0][2] + (($palette[1][2] - $palette[0][2]) * $ratio));
            imageline($image, 0, $y, $width, $y, imagecolorallocate($image, $r, $g, $b));
        }

        imagefilledellipse($image, (int) ($width * 0.2), (int) ($height * 0.18), 260, 260, $accent);
        imagefilledellipse($image, (int) ($width * 0.82), (int) ($height * 0.12), 180, 180, $mist);
        imagefilledellipse($image, (int) ($width * 0.78), (int) ($height * 0.82), 320, 320, $accent);

        if ($portrait) {
            imagefilledellipse($image, (int) ($width * 0.5), (int) ($height * 0.42), 260, 260, $white);
            imagefilledrectangle($image, (int) ($width * 0.32), (int) ($height * 0.52), (int) ($width * 0.68), (int) ($height * 0.85), $white);
            imagefilledellipse($image, (int) ($width * 0.5), (int) ($height * 0.30), 90, 90, $ink);
            imagefilledrectangle($image, (int) ($width * 0.37), (int) ($height * 0.62), (int) ($width * 0.63), (int) ($height * 0.82), $middle);
        } else {
            imagefilledrectangle($image, 80, 90, $width - 80, $height - 160, $white);
            imagerectangle($image, 80, 90, $width - 80, $height - 160, $ink);
            imageline($image, 120, 160, $width - 120, $height - 260, $accent);
            imagefilledellipse($image, (int) ($width * 0.35), (int) ($height * 0.45), 180, 180, $middle);
            imagefilledellipse($image, (int) ($width * 0.68), (int) ($height * 0.38), 140, 140, $accent);
        }

        imagestring($image, 5, 48, $height - 120, $this->ascii($title), $white);
        imagestring($image, 4, 48, $height - 88, $this->ascii($subtitle), $white);
        imagestring($image, 3, 48, 36, strtoupper($this->ascii($badge)), $white);

        imagejpeg($image, $path, 88);
        imagedestroy($image);

        return $path;
    }

    private function cleanupTempFile(?string $path): void
    {
        if (is_string($path) && $path !== '' && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @return array{lat: float, lon: float}
     */
    private function jitterCoordinates(float $lat, float $lon): array
    {
        $latOffsetKm = random_int(-15000, 15000) / 1000;
        $lonOffsetKm = random_int(-15000, 15000) / 1000;

        $latShift = $latOffsetKm / 111;
        $lonShift = $lonOffsetKm / max(30.0, 111 * cos(deg2rad($lat)));

        return [
            'lat' => $lat + $latShift,
            'lon' => $lon + $lonShift,
        ];
    }

    private function ascii(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return $ascii === false ? $value : $ascii;
    }
}
