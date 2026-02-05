<?php

namespace App\Service;

use App\Entity\DocumentIdentite;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

final class AccountDeletionService
{
    public function __construct(
        private EntityManagerInterface $em,
        private string $identityDocumentsDir,
    ) {}

    public function softDeleteUtilisateur(Utilisateur $user): void
    {
        $id = $user->getId();
        if ($id === null) {
            throw new \RuntimeException('Utilisateur non persisté.');
        }

        // 1) Supprimer le document d'identité (sensible) + fichier
        $doc = $this->em->getRepository(DocumentIdentite::class)->findOneBy(['utilisateur' => $user]);
        if ($doc instanceof DocumentIdentite) {
            // photoDocument = nom de fichier chez vous
            $this->deleteIdentityFileIfExists((string) $doc->getPhotoDocument());
            $this->em->remove($doc);
        }

        // 2) Anonymisation minimale (choix B)
        $user->setStatutCompte(Utilisateur::STATUT_SUPPRIME);
        $user->setPseudo('Utilisateur supprimé #'.$id);

        // Email unique pour éviter collisions (email est unique)
        $user->setEmail(sprintf('deleted_%d_%s@example.invalid', $id, bin2hex(random_bytes(6))));

        // Données personnelles
        $user->setDescription(null);
        $user->setVille(null);
        $user->setQuartier(null);
        $user->setPhotos(null);

        // Option : on peut aussi vider le genre si vous le considérez comme perso
        // $user->setGenre(null);

        // 3) Flush
        $this->em->flush();
    }

    private function deleteIdentityFileIfExists(string $filename): void
    {
        $filename = trim($filename);
        if ($filename === '') {
            return;
        }

        $path = rtrim($this->identityDocumentsDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }

}
