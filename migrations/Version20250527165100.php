<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250527165100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Change external_id column in product table to VARCHAR to support large Shopify IDs';
    }

    public function up(Schema $schema): void
    {
        // Change external_id column to VARCHAR(255)
        $this->addSql('ALTER TABLE product MODIFY external_id VARCHAR(255) NULL');
    }

    public function down(Schema $schema): void
    {
        // Change external_id column back to INT
        $this->addSql('ALTER TABLE product MODIFY external_id INT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
