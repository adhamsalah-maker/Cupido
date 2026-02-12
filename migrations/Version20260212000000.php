<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration pour insérer les données des centres d'intérêt
 */
final class Version20260212000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Insert centre_interet data';
    }

    public function up(Schema $schema): void
    {
        $noms = [
            'Cinéma', 'Musique', 'Sport', 'Voyage', 'Cuisine', 'Lecture',
            'Jeux vidéo', 'Art', 'Photographie', 'Randonnée', 'Danse', 'Séries',
            'Animaux', 'Tech', 'Mode', 'Nature', 'Fitness', 'Théâtre',
        ];

        foreach ($noms as $nom) {
            $this->addSql(
                'INSERT INTO centre_interet (nom) VALUES (?)',
                [$nom]
            );
        }
    }

    public function down(Schema $schema): void
    {
        $noms = [
            'Cinéma', 'Musique', 'Sport', 'Voyage', 'Cuisine', 'Lecture',
            'Jeux vidéo', 'Art', 'Photographie', 'Randonnée', 'Danse', 'Séries',
            'Animaux', 'Tech', 'Mode', 'Nature', 'Fitness', 'Théâtre',
        ];

        foreach ($noms as $nom) {
            $this->addSql(
                'DELETE FROM centre_interet WHERE nom = ?',
                [$nom]
            );
        }
    }
}

