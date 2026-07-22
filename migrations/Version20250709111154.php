<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250709111154 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Update UsageRecord structure for monthly billing: replace record_date with year/month fields and add deletion counters';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE usage_record ADD year INT NOT NULL, ADD month INT NOT NULL, ADD laser_jobs_deleted INT NOT NULL, ADD orders_deleted INT NOT NULL, ADD updated_at DATETIME NOT NULL, DROP record_date');
        $this->addSql('CREATE UNIQUE INDEX user_year_month_unique ON usage_record (user_id, year, month)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX user_year_month_unique ON usage_record');
        $this->addSql('ALTER TABLE usage_record ADD record_date DATE NOT NULL, DROP year, DROP month, DROP laser_jobs_deleted, DROP orders_deleted, DROP updated_at');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
