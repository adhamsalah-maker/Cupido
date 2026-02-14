<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260214003235 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE parametres_utilisateur ADD visibilite_age_min INT DEFAULT NULL');
        $this->addSql('ALTER TABLE parametres_utilisateur ADD visibilite_age_max INT DEFAULT NULL');
        $this->addSql('ALTER TABLE parametres_utilisateur ADD visibilite_genre VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE parametres_utilisateur ADD visibilite_ville VARCHAR(50) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE parametres_utilisateur DROP visibilite_age_min');
        $this->addSql('ALTER TABLE parametres_utilisateur DROP visibilite_age_max');
        $this->addSql('ALTER TABLE parametres_utilisateur DROP visibilite_genre');
        $this->addSql('ALTER TABLE parametres_utilisateur DROP visibilite_ville');
    }
}
