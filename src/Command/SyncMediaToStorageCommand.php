<?php

namespace App\Command;

use App\Entity\DocumentIdentite;
use App\Entity\Utilisateur;
use App\Repository\DocumentIdentiteRepository;
use App\Repository\UtilisateurRepository;
use App\Service\MediaStorage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:media:sync',
    description: 'Synchronise les photos et documents locaux vers le stockage partagé configuré.',
)]
final class SyncMediaToStorageCommand extends Command
{
    public function __construct(
        private readonly MediaStorage $mediaStorage,
        private readonly UtilisateurRepository $utilisateurRepository,
        private readonly DocumentIdentiteRepository $documentIdentiteRepository,
        private readonly string $photosDirectory,
        private readonly string $identityDocumentsDir,
        private readonly string $storageDriver,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Synchronisation du stockage média');

        if (!$this->mediaStorage->isRemoteStorageEnabled()) {
            $io->warning(sprintf(
                'Le stockage distant n’est pas actif. Vérifie APP_STORAGE_DRIVER (actuel: %s), SUPABASE_URL et SUPABASE_SERVICE_ROLE_KEY.',
                $this->storageDriver
            ));

            return Command::FAILURE;
        }

        [$photoSynced, $photoMissing, $photoFailed] = $this->syncPhotos();
        [$docSynced, $docMissing, $docFailed] = $this->syncDocuments();

        $io->definitionList(
            ['Photos synchronisées' => (string) $photoSynced],
            ['Photos manquantes localement' => (string) $photoMissing],
            ['Photos en erreur' => (string) $photoFailed],
            ['Documents synchronisés' => (string) $docSynced],
            ['Documents manquants localement' => (string) $docMissing],
            ['Documents en erreur' => (string) $docFailed],
        );

        if ($photoFailed > 0 || $docFailed > 0) {
            $io->warning('La synchronisation est terminée avec des erreurs. Consulte la sortie ci-dessus pour les fichiers concernés.');

            return Command::FAILURE;
        }

        $io->success('Les médias référencés en base sont maintenant disponibles dans le stockage partagé.');

        return Command::SUCCESS;
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function syncPhotos(): array
    {
        $synced = 0;
        $missing = 0;
        $failed = 0;

        foreach ($this->collectReferencedPhotos() as $storedPath) {
            $sourcePath = $this->photosDirectory . DIRECTORY_SEPARATOR . $storedPath;

            if (!is_file($sourcePath)) {
                ++$missing;
                continue;
            }

            try {
                $this->mediaStorage->uploadProfilePhotoFromPath($sourcePath, $storedPath);
                ++$synced;
            } catch (\Throwable) {
                ++$failed;
            }
        }

        return [$synced, $missing, $failed];
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function syncDocuments(): array
    {
        $synced = 0;
        $missing = 0;
        $failed = 0;

        /** @var DocumentIdentite $document */
        foreach ($this->documentIdentiteRepository->findAll() as $document) {
            $storedPath = trim($document->getPhotoDocument());
            if ($storedPath === '') {
                continue;
            }

            $sourcePath = $this->identityDocumentsDir . DIRECTORY_SEPARATOR . $storedPath;
            if (!is_file($sourcePath)) {
                ++$missing;
                continue;
            }

            try {
                $this->mediaStorage->uploadIdentityDocumentFromPath($sourcePath, $storedPath);
                ++$synced;
            } catch (\Throwable) {
                ++$failed;
            }
        }

        return [$synced, $missing, $failed];
    }

    /**
     * @return string[]
     */
    private function collectReferencedPhotos(): array
    {
        $paths = [];

        /** @var Utilisateur $user */
        foreach ($this->utilisateurRepository->findAll() as $user) {
            $profilePhoto = trim((string) $user->getPhotoProfil());
            if ($profilePhoto !== '') {
                $paths[$profilePhoto] = true;
            }

            foreach ($user->getPhotos() ?? [] as $photo) {
                $photo = trim((string) $photo);
                if ($photo !== '') {
                    $paths[$photo] = true;
                }
            }
        }

        return array_keys($paths);
    }
}
