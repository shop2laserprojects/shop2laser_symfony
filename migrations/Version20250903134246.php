<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250903134246 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add token_secret field for secure API token validation';
    }

    public function up(Schema $schema): void
    {
        // Add token_secret field as nullable first
        $this->addSql('ALTER TABLE api_token ADD token_secret VARCHAR(255) NULL');

        // Disable existing tokens since they don't have a secret
        // They'll need to be regenerated with the new secure system
        $this->addSql('UPDATE api_token SET is_active = 0 WHERE token_secret IS NULL');

        // Set a placeholder value for existing tokens to avoid NOT NULL constraint issues
        $this->addSql('UPDATE api_token SET token_secret = \'DISABLED_TOKEN\' WHERE token_secret IS NULL');

        // Now make the field NOT NULL for future tokens
        $this->addSql('ALTER TABLE api_token MODIFY COLUMN token_secret VARCHAR(255) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE api_token DROP token_secret');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
