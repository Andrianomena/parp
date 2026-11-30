<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Numéro de série des employés en texte, sur 4 caractères minimum
 * (101 → 0101), et formats des séquences : %04d (employés), %03d (badges).
 */
final class Version20261123085253 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Numéro de série des employés en texte (0101) ; formats des séquences %04d et %03d';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE employee CHANGE serial_number serial_number VARCHAR(20) DEFAULT NULL');
        $this->addSql("UPDATE employee SET serial_number = LPAD(serial_number, 4, '0') WHERE serial_number IS NOT NULL AND CHAR_LENGTH(serial_number) < 4");
        $this->addSql("UPDATE sequence SET format = '%04d' WHERE name = 'employee_serial_number' AND year IS NULL");
        $this->addSql("UPDATE sequence SET format = '%03d' WHERE name = 'badge_physical_number' AND year IS NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE sequence SET format = '%d' WHERE name = 'employee_serial_number' AND year IS NULL");
        $this->addSql("UPDATE sequence SET format = '%05d' WHERE name = 'badge_physical_number' AND year IS NULL");
        $this->addSql('ALTER TABLE employee CHANGE serial_number serial_number INT DEFAULT NULL');
    }
}
