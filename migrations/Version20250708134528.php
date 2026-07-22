<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250708134528 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add data retention settings to User entity and create UsageRecord entity for billing purposes';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE usage_record (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, record_date DATE NOT NULL, laser_jobs_processed INT NOT NULL, orders_processed INT NOT NULL, engravings_count INT NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_C1BB8EE9A76ED395 (user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE usage_record ADD CONSTRAINT FK_C1BB8EE9A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user ADD laser_job_retention_days INT DEFAULT 60 NOT NULL, ADD order_retention_days INT DEFAULT 60 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE usage_record DROP FOREIGN KEY FK_C1BB8EE9A76ED395');
        $this->addSql('DROP TABLE usage_record');
        $this->addSql('ALTER TABLE `user` DROP laser_job_retention_days, DROP order_retention_days');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
