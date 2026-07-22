<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260423071251 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // FK auf grid.laser_id nur hinzufügen wenn noch nicht vorhanden
        $gridFkExists = $this->connection->fetchOne(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = 'grid'
               AND CONSTRAINT_NAME = 'FK_2E20D9374BF5DEAB'"
        );
        if (!$gridFkExists) {
            $this->addSql(
                'ALTER TABLE grid ADD CONSTRAINT FK_2E20D9374BF5DEAB FOREIGN KEY (laser_id) REFERENCES laser (uuid)'
            );
        }

        // importer-Spalte nur hinzufügen wenn noch nicht vorhanden
        $importerColExists = $this->connection->fetchOne(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'order'
               AND COLUMN_NAME = 'importer'"
        );
        if (!$importerColExists) {
            $this->addSql('ALTER TABLE `order` ADD importer VARCHAR(50) DEFAULT NULL');
        }

        // FK auf order_import_credential.user_id nur hinzufügen wenn noch nicht vorhanden
        $credFkExists = $this->connection->fetchOne(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = 'order_import_credential'
               AND CONSTRAINT_NAME = 'FK_D3966903A76ED395'"
        );
        if (!$credFkExists) {
            $this->addSql(
                'ALTER TABLE order_import_credential ADD CONSTRAINT FK_D3966903A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)'
            );
        }

        $this->addSql(
            'ALTER TABLE user CHANGE laser_job_retention_days laser_job_retention_days INT DEFAULT 60 NOT NULL'
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE `order` DROP importer');
        $this->addSql('ALTER TABLE `user` CHANGE laser_job_retention_days laser_job_retention_days INT DEFAULT NULL');
        $this->addSql('ALTER TABLE grid DROP FOREIGN KEY FK_2E20D9374BF5DEAB');
        $this->addSql('ALTER TABLE order_import_credential DROP FOREIGN KEY FK_D3966903A76ED395');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
