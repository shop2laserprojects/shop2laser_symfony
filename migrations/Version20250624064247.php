<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250624064247 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE product_import_job (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, status VARCHAR(20) NOT NULL, channels JSON NOT NULL COMMENT \'(DC2Type:json)\', started_at DATETIME DEFAULT NULL, completed_at DATETIME DEFAULT NULL, total_imported INT NOT NULL, import_details JSON NOT NULL COMMENT \'(DC2Type:json)\', error_message LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_FCD21F53A76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE product_import_job ADD CONSTRAINT FK_FCD21F53A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product_import_job DROP FOREIGN KEY FK_FCD21F53A76ED395');
        $this->addSql('DROP TABLE product_import_job');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
