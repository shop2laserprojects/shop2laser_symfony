<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260219214554 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add origin_point field to laser table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE laser ADD origin_point VARCHAR(20) DEFAULT \'top_left\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE laser DROP origin_point');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
