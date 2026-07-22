<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251002133258 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE color CHANGE cycles cycles INT NOT NULL');

        // Drop the old single-column unique index if it exists
        $this->addSql(
            '
            SET @index_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS 
                WHERE TABLE_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'color\' 
                AND INDEX_NAME = \'UNIQ_665648E977153098\');
            SET @sql = IF(@index_exists > 0, 
                \'DROP INDEX UNIQ_665648E977153098 ON color\', 
                \'SELECT "Index does not exist" AS message\');
            PREPARE stmt FROM @sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        '
        );

        // Create the correct composite unique index if it doesn't exist
        $this->addSql(
            '
            SET @index_exists = (SELECT COUNT(*) FROM information_schema.STATISTICS 
                WHERE TABLE_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'color\' 
                AND INDEX_NAME = \'UNIQ_COLOR_CODE_USER\');
            SET @sql = IF(@index_exists = 0, 
                \'CREATE UNIQUE INDEX UNIQ_COLOR_CODE_USER ON color (code, user_id)\', 
                \'SELECT "Index already exists" AS message\');
            PREPARE stmt FROM @sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        '
        );

        // Check if FKs already exist before creating
        $this->addSql(
            '
            SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
                WHERE CONSTRAINT_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'usage_event\' 
                AND CONSTRAINT_NAME = \'FK_B1606959A76ED395\' 
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\');
            SET @sql = IF(@fk_exists = 0, 
                \'ALTER TABLE usage_event ADD CONSTRAINT FK_B1606959A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)\', 
                \'SELECT "FK already exists" AS message\');
            PREPARE stmt FROM @sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        '
        );

        $this->addSql(
            '
            SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
                WHERE CONSTRAINT_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'usage_event\' 
                AND CONSTRAINT_NAME = \'FK_B16069598DB60186\' 
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\');
            SET @sql = IF(@fk_exists = 0, 
                \'ALTER TABLE usage_event ADD CONSTRAINT FK_B16069598DB60186 FOREIGN KEY (task_id) REFERENCES task (uuid)\', 
                \'SELECT "FK already exists" AS message\');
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
        $this->addSql('DROP INDEX UNIQ_665648E977153098 ON color');
        $this->addSql('ALTER TABLE color CHANGE cycles cycles INT DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
