<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250828060557 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'CREATE TABLE api_token (id INT AUTO_INCREMENT NOT NULL, user_uuid VARCHAR(36) NOT NULL, uuid VARCHAR(36) NOT NULL, token_hash VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, permissions JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', rate_limit INT NOT NULL, ip_whitelist JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', created_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', expires_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', last_used_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', is_active TINYINT(1) NOT NULL, UNIQUE INDEX UNIQ_7BA2F5EBD17F50A6 (uuid), UNIQUE INDEX UNIQ_7BA2F5EBB3BC57DA (token_hash), INDEX idx_token_hash (token_hash), INDEX idx_user_uuid (user_uuid), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB'
        );
        $this->addSql(
            'ALTER TABLE api_token ADD CONSTRAINT FK_7BA2F5EBABFE1C6F FOREIGN KEY (user_uuid) REFERENCES `user` (uuid)'
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE api_token DROP FOREIGN KEY FK_7BA2F5EBABFE1C6F');
        $this->addSql('DROP TABLE api_token');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
