<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250713083350 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE grid CHANGE start_margin_top start_margin_top DOUBLE PRECISION DEFAULT NULL, CHANGE start_margin_left start_margin_left DOUBLE PRECISION DEFAULT NULL, CHANGE column_margin column_margin DOUBLE PRECISION DEFAULT NULL, CHANGE row_margin row_margin DOUBLE PRECISION DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE grid CHANGE start_margin_top start_margin_top DOUBLE PRECISION NOT NULL, CHANGE start_margin_left start_margin_left DOUBLE PRECISION NOT NULL, CHANGE column_margin column_margin DOUBLE PRECISION NOT NULL, CHANGE row_margin row_margin DOUBLE PRECISION NOT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
