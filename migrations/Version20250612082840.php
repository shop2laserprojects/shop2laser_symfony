<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250612082840 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE authentication_method (id INT AUTO_INCREMENT NOT NULL, user_uuid VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, is_active TINYINT(1) NOT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL, type VARCHAR(255) NOT NULL, credential_id VARCHAR(255) DEFAULT NULL, public_key LONGTEXT DEFAULT NULL, user_handle VARCHAR(255) DEFAULT NULL, sign_count INT DEFAULT NULL, aaguid VARCHAR(255) DEFAULT NULL, device_name VARCHAR(255) DEFAULT NULL, manufacturer VARCHAR(255) DEFAULT NULL, model VARCHAR(255) DEFAULT NULL, INDEX IDX_17DA06C6ABFE1C6F (user_uuid), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE trusted_device (id INT AUTO_INCREMENT NOT NULL, user_uuid VARCHAR(36) NOT NULL, device_fingerprint VARCHAR(255) NOT NULL, device_name VARCHAR(255) NOT NULL, user_agent VARCHAR(255) DEFAULT NULL, ip_address VARCHAR(45) DEFAULT NULL, created_at DATETIME NOT NULL, expires_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL, is_active TINYINT(1) NOT NULL, INDEX IDX_F37E8F7BABFE1C6F (user_uuid), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE authentication_method ADD CONSTRAINT FK_17DA06C6ABFE1C6F FOREIGN KEY (user_uuid) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE trusted_device ADD CONSTRAINT FK_F37E8F7BABFE1C6F FOREIGN KEY (user_uuid) REFERENCES `user` (uuid)');
        $this->addSql('ALTER TABLE user ADD two_factor_enabled TINYINT(1) NOT NULL, ADD totp_secret VARCHAR(255) DEFAULT NULL, ADD backup_codes JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', ADD security_level VARCHAR(50) DEFAULT NULL, ADD last_login_country VARCHAR(2) DEFAULT NULL, ADD trusted_countries JSON DEFAULT NULL COMMENT \'(DC2Type:json)\'');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE authentication_method DROP FOREIGN KEY FK_17DA06C6ABFE1C6F');
        $this->addSql('ALTER TABLE trusted_device DROP FOREIGN KEY FK_F37E8F7BABFE1C6F');
        $this->addSql('DROP TABLE authentication_method');
        $this->addSql('DROP TABLE trusted_device');
        $this->addSql('ALTER TABLE `user` DROP two_factor_enabled, DROP totp_secret, DROP backup_codes, DROP security_level, DROP last_login_country, DROP trusted_countries');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
