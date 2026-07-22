<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250505105730 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE file_transfer_credential (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, type VARCHAR(50) NOT NULL, is_active TINYINT(1) NOT NULL, server VARCHAR(255) NOT NULL, username VARCHAR(255) NOT NULL, encrypted_password VARCHAR(1000) NOT NULL, base_path VARCHAR(255) NOT NULL, ctime DATETIME NOT NULL, mtime DATETIME NOT NULL, INDEX IDX_B2315A32A76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE file_transfer_credential ADD CONSTRAINT FK_B2315A32A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE file_transfer_credential DROP FOREIGN KEY FK_B2315A32A76ED395');
        $this->addSql('DROP TABLE file_transfer_credential');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
