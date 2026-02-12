<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260212085155 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER INDEX uniq_e1e0e4e06c6e55b5 RENAME TO uniq_centre_interet_nom');
        $this->addSql('CREATE UNIQUE INDEX uniq_conversation_pair ON conversation (id_utilisateur_1, id_utilisateur_2)');
        $this->addSql('CREATE INDEX idx_document_statut ON document_identite (statut_verification)');
        $this->addSql('ALTER INDEX idx_f15544d250eae44 RENAME TO idx_document_user');
        $this->addSql('CREATE INDEX idx_doc_acces_document_date ON document_identite_acces (id_document, acces_le)');
        $this->addSql('ALTER INDEX idx_e09c7256c856b583 RENAME TO idx_doc_acces_moderateur');
        $this->addSql('CREATE INDEX idx_like_date ON "like" (date_like)');
        $this->addSql('CREATE UNIQUE INDEX uniq_like_emetteur_cible ON "like" (id_emetteur, id_cible)');
        $this->addSql('ALTER INDEX idx_ac6340b355facb43 RENAME TO idx_like_emetteur');
        $this->addSql('ALTER INDEX idx_ac6340b3fd8ad0b RENAME TO idx_like_cible');
        $this->addSql('CREATE INDEX idx_message_conv_date ON message (id_conversation, date_envoi)');
        $this->addSql('CREATE INDEX idx_notification_user_lu_date ON notification (id_utilisateur, lu, date_creation)');
        $this->addSql('CREATE INDEX idx_signalement_statut ON signalement (statut)');
        $this->addSql('CREATE INDEX idx_signalement_type ON signalement (type_cible)');
        $this->addSql('ALTER INDEX uniq_1d1c63b386cc499d RENAME TO uniq_utilisateur_pseudo');
        $this->addSql('ALTER INDEX uniq_1d1c63b3e7927c74 RENAME TO uniq_utilisateur_email');
        $this->addSql('CREATE UNIQUE INDEX uniq_uci ON utilisateur_centre_interet (id_utilisateur, id_centre_interet)');
        $this->addSql('ALTER INDEX idx_e272dbbd50eae44 RENAME TO idx_uci_utilisateur');
        $this->addSql('ALTER INDEX idx_e272dbbddc8659e6 RENAME TO idx_uci_centre');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER INDEX uniq_centre_interet_nom RENAME TO uniq_e1e0e4e06c6e55b5');
        $this->addSql('DROP INDEX uniq_conversation_pair');
        $this->addSql('DROP INDEX idx_document_statut');
        $this->addSql('ALTER INDEX idx_document_user RENAME TO idx_f15544d250eae44');
        $this->addSql('DROP INDEX idx_doc_acces_document_date');
        $this->addSql('ALTER INDEX idx_doc_acces_moderateur RENAME TO idx_e09c7256c856b583');
        $this->addSql('DROP INDEX idx_like_date');
        $this->addSql('DROP INDEX uniq_like_emetteur_cible');
        $this->addSql('ALTER INDEX idx_like_cible RENAME TO idx_ac6340b3fd8ad0b');
        $this->addSql('ALTER INDEX idx_like_emetteur RENAME TO idx_ac6340b355facb43');
        $this->addSql('DROP INDEX idx_message_conv_date');
        $this->addSql('DROP INDEX idx_notification_user_lu_date');
        $this->addSql('DROP INDEX idx_signalement_statut');
        $this->addSql('DROP INDEX idx_signalement_type');
        $this->addSql('ALTER INDEX uniq_utilisateur_pseudo RENAME TO uniq_1d1c63b386cc499d');
        $this->addSql('ALTER INDEX uniq_utilisateur_email RENAME TO uniq_1d1c63b3e7927c74');
        $this->addSql('DROP INDEX uniq_uci');
        $this->addSql('ALTER INDEX idx_uci_centre RENAME TO idx_e272dbbddc8659e6');
        $this->addSql('ALTER INDEX idx_uci_utilisateur RENAME TO idx_e272dbbd50eae44');
    }
}
