<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250715153618 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // Check if columns exist before dropping them
        $this->addSql('ALTER TABLE product DROP COLUMN IF EXISTS external_id');
        $this->addSql('ALTER TABLE product DROP COLUMN IF EXISTS external_article_number');
    }

    public function down(Schema $schema): void
    {
        // Add columns back if they don't exist
        $this->addSql('ALTER TABLE product ADD COLUMN IF NOT EXISTS external_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE product ADD COLUMN IF NOT EXISTS external_article_number VARCHAR(255) DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
