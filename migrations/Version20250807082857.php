<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250807082857 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE order_import_job (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, status VARCHAR(20) NOT NULL, filename VARCHAR(255) NOT NULL, import_strategy VARCHAR(20) NOT NULL, started_at DATETIME DEFAULT NULL, completed_at DATETIME DEFAULT NULL, import_stats JSON NOT NULL COMMENT \'(DC2Type:json)\', error_message LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_DC6FBD2DA76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB'
        );
        $this->addSql(
            'ALTER TABLE order_import_job ADD CONSTRAINT FK_DC6FBD2DA76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)'
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE order_import_job DROP FOREIGN KEY FK_DC6FBD2DA76ED395');
        $this->addSql('DROP TABLE order_import_job');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
