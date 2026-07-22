<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250615075212 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE webauthn_credentials (id VARCHAR(255) NOT NULL, user_uuid VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, public_key_credential_id LONGTEXT NOT NULL, type VARCHAR(50) NOT NULL, transports JSON NOT NULL COMMENT \'(DC2Type:json)\', attestation_type VARCHAR(50) NOT NULL, credential_public_key LONGTEXT NOT NULL, user_handle VARCHAR(255) NOT NULL, counter INT NOT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL, INDEX IDX_DFEA8490ABFE1C6F (user_uuid), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE webauthn_credentials ADD CONSTRAINT FK_DFEA8490ABFE1C6F FOREIGN KEY (user_uuid) REFERENCES `user` (uuid)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE webauthn_credentials DROP FOREIGN KEY FK_DFEA8490ABFE1C6F');
        $this->addSql('DROP TABLE webauthn_credentials');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
