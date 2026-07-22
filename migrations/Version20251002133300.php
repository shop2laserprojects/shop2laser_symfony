<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Cleanup old usage tracking system - remove usage_record table and used_engravings_count from subscription
 */
final class Version20251002133300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Clean up old usage tracking system: remove usage_record table and used_engravings_count column from subscription table';
    }

    public function up(Schema $schema): void
    {
        // Remove usage_record table if it exists (was not properly synced with code)
        $this->addSql('DROP TABLE IF EXISTS usage_record');

        // Check and remove used_engravings_count column from subscription table if it exists
        $this->addSql(
            'SET @column_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
                       WHERE TABLE_SCHEMA = DATABASE() 
                       AND TABLE_NAME = "subscription" 
                       AND COLUMN_NAME = "used_engravings_count")'
        );

        $this->addSql(
            'SET @sql = IF(@column_exists > 0, 
                       "ALTER TABLE subscription DROP COLUMN used_engravings_count", 
                       "SELECT 1")'
        );

        $this->addSql('PREPARE stmt FROM @sql');
        $this->addSql('EXECUTE stmt');
        $this->addSql('DEALLOCATE PREPARE stmt');
    }

    public function down(Schema $schema): void
    {
        // We don't recreate the old problematic structure in down()
        // as it was inconsistent and should not be restored
        $this->addSql('-- Cannot recreate old inconsistent usage tracking structure');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
