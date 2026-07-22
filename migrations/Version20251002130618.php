<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251002130618 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // Ensure user.uuid has an index (should already be PRIMARY KEY, but let's be safe)
        $this->addSql('ALTER TABLE user ADD INDEX IF NOT EXISTS idx_user_uuid (uuid)');

        // Ensure task.uuid has an index
        $this->addSql('ALTER TABLE task ADD INDEX IF NOT EXISTS idx_task_uuid (uuid)');

        // Fix NULL values in color.cycles before changing to NOT NULL
        $this->addSql('UPDATE color SET cycles = 1 WHERE cycles IS NULL');

        // Create usage_event table if it doesn't exist
        $this->addSql(
            'CREATE TABLE IF NOT EXISTS usage_event (
            uuid BINARY(16) NOT NULL COMMENT \'(DC2Type:uuid)\', 
            user_id BINARY(16) NOT NULL COMMENT \'(DC2Type:uuid)\', 
            task_id BINARY(16) NOT NULL COMMENT \'(DC2Type:uuid)\', 
            engravings_count INT NOT NULL, 
            occurred_at DATETIME NOT NULL, 
            stripe_reported TINYINT(1) DEFAULT 0 NOT NULL, 
            stripe_reported_at DATETIME DEFAULT NULL, 
            created_at DATETIME NOT NULL, 
            INDEX IDX_B1606959A76ED395 (user_id), 
            INDEX IDX_B16069598DB60186 (task_id), 
            INDEX idx_user_occurred (user_id, occurred_at), 
            INDEX idx_stripe_pending (stripe_reported, occurred_at), 
            PRIMARY KEY(uuid)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB'
        );

        // Add foreign keys if they don't exist yet
        // Check and add FK for user_id
        $this->addSql(
            '
            SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
                WHERE CONSTRAINT_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'usage_event\' 
                AND CONSTRAINT_NAME = \'FK_B1606959A76ED395\' 
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\');
            SET @sql = IF(@fk_exists = 0, 
                \'ALTER TABLE usage_event ADD CONSTRAINT FK_B1606959A76ED395 FOREIGN KEY (user_id) REFERENCES user (uuid) ON DELETE CASCADE\', 
                \'SELECT "FK already exists" AS message\');
            PREPARE stmt FROM @sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        '
        );

        // Check and add FK for task_id
        $this->addSql(
            '
            SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
                WHERE CONSTRAINT_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'usage_event\' 
                AND CONSTRAINT_NAME = \'FK_B16069598DB60186\' 
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\');
            SET @sql = IF(@fk_exists = 0, 
                \'ALTER TABLE usage_event ADD CONSTRAINT FK_B16069598DB60186 FOREIGN KEY (task_id) REFERENCES task (uuid) ON DELETE CASCADE\', 
                \'SELECT "FK already exists" AS message\');
            PREPARE stmt FROM @sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        '
        );

        // Other changes
        $this->addSql('ALTER TABLE color CHANGE cycles cycles INT NOT NULL');

        // Create unique index only if it doesn't exist
        $this->addSql(
            '
            SET @index_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS 
                WHERE TABLE_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'color\' 
                AND INDEX_NAME = \'UNIQ_665648E977153098\');
            SET @sql = IF(@index_exists = 0, 
                \'CREATE UNIQUE INDEX UNIQ_665648E977153098 ON color (code)\', 
                \'SELECT "Index already exists" AS message\');
            PREPARE stmt FROM @sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        '
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE usage_event DROP FOREIGN KEY FK_B1606959A76ED395');
        $this->addSql('ALTER TABLE usage_event DROP FOREIGN KEY FK_B16069598DB60186');
        $this->addSql('DROP TABLE usage_event');
        $this->addSql('DROP INDEX UNIQ_665648E977153098 ON color');
        $this->addSql('ALTER TABLE color CHANGE cycles cycles INT DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
