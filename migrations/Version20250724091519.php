<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250724091519 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product DROP work_area_width, DROP work_area_height, DROP work_area_offset_top, DROP work_area_offset_border');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product ADD work_area_width DOUBLE PRECISION DEFAULT NULL, ADD work_area_height DOUBLE PRECISION DEFAULT NULL, ADD work_area_offset_top DOUBLE PRECISION DEFAULT NULL, ADD work_area_offset_border DOUBLE PRECISION DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
