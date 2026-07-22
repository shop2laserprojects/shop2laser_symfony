<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250715122041 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE product_channel (uuid VARCHAR(36) NOT NULL, product_id VARCHAR(36) NOT NULL, channel VARCHAR(50) NOT NULL, external_id VARCHAR(255) NOT NULL, external_article_number VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_732095F74584665A (product_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE product_channel ADD CONSTRAINT FK_732095F74584665A FOREIGN KEY (product_id) REFERENCES product (uuid) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product_channel DROP FOREIGN KEY FK_732095F74584665A');
        $this->addSql('DROP TABLE product_channel');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
