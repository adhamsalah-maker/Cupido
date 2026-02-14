<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260213163732 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE parametres_utilisateur DROP visibilite_profil');
        $this->addSql('ALTER TABLE utilisateur ADD statut_visibilite BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE utilisateur DROP niveau_visibilite');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE parametres_utilisateur ADD visibilite_profil VARCHAR(30) DEFAULT \'TOUT_LE_MONDE\' NOT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD niveau_visibilite VARCHAR(30) DEFAULT \'TOUT_LE_MONDE\' NOT NULL');
        $this->addSql('ALTER TABLE utilisateur DROP statut_visibilite');
    }
}
