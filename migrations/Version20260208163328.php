<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260208163328 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // Create order_import_credential table for WebDAV/FTP order imports
        $this->addSql(
            'CREATE TABLE order_import_credential (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, type VARCHAR(50) NOT NULL, is_active TINYINT(1) NOT NULL, server VARCHAR(255) NOT NULL, username VARCHAR(255) NOT NULL, encrypted_password VARCHAR(1000) NOT NULL, import_path VARCHAR(255) NOT NULL, processed_path VARCHAR(255) NOT NULL, failed_path VARCHAR(255) NOT NULL, notify_emails JSON NOT NULL COMMENT \'(DC2Type:json)\', polling_interval INT NOT NULL, last_import_at DATETIME DEFAULT NULL, ctime DATETIME NOT NULL, mtime DATETIME NOT NULL, INDEX IDX_D3966903A76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB'
        );
        $this->addSql(
            'ALTER TABLE order_import_credential ADD CONSTRAINT FK_D3966903A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)'
        );
    }

    public function down(Schema $schema): void
    {
        // Drop order_import_credential table
        $this->addSql('ALTER TABLE order_import_credential DROP FOREIGN KEY FK_D3966903A76ED395');
        $this->addSql('DROP TABLE order_import_credential');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
