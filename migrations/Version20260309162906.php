<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260309162906 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE order_import_credential ADD config JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', CHANGE import_path import_path VARCHAR(255) DEFAULT NULL, CHANGE processed_path processed_path VARCHAR(255) DEFAULT NULL, CHANGE failed_path failed_path VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE order_import_credential DROP config, CHANGE import_path import_path VARCHAR(255) NOT NULL, CHANGE processed_path processed_path VARCHAR(255) NOT NULL, CHANGE failed_path failed_path VARCHAR(255) NOT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
