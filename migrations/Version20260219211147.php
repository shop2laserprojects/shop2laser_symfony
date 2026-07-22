<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260219211147 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // Prüfe ob die Spalte bereits existiert (könnte durch eine nicht-registrierte Migration erstellt worden sein)
        $columns = $this->connection->fetchAllAssociative('SHOW COLUMNS FROM laser');
        $columnNames = array_column($columns, 'Field');

        if (!in_array('type', $columnNames, true)) {
            $this->addSql("ALTER TABLE laser ADD type VARCHAR(20) NOT NULL DEFAULT 'laser'");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE laser DROP COLUMN type');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
