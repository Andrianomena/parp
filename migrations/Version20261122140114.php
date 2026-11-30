<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sessions de l'application mobile de scan de badges (jetons de rafraîchissement).
 *
 * Migration additive : nouvelle table uniquement. Générée par make:migration
 * puis réduite à cette table (le diff contenait aussi des clés étrangères
 * absentes de la base locale, sans rapport avec ce changement).
 */
final class Version20261122140114 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée la table des sessions de l’application mobile de scan';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE mobile_session (id INT AUTO_INCREMENT NOT NULL, refresh_token_hash VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, last_refreshed_at DATETIME DEFAULT NULL, revoked_at DATETIME DEFAULT NULL, device VARCHAR(120) DEFAULT NULL, user_id INT NOT NULL, zone_id INT NOT NULL, UNIQUE INDEX UNIQ_30EE18217288F9EC (refresh_token_hash), INDEX idx_mobile_session_user (user_id), INDEX IDX_30EE18219F2C3FAB (zone_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE mobile_session ADD CONSTRAINT FK_30EE1821A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE mobile_session ADD CONSTRAINT FK_30EE18219F2C3FAB FOREIGN KEY (zone_id) REFERENCES checkpoint (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mobile_session DROP FOREIGN KEY FK_30EE1821A76ED395');
        $this->addSql('ALTER TABLE mobile_session DROP FOREIGN KEY FK_30EE18219F2C3FAB');
        $this->addSql('DROP TABLE mobile_session');
    }
}
