<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251027143745 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // Update Task FKs to CASCADE
        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB252CF16895');
        $this->addSql(
            'ALTER TABLE task ADD CONSTRAINT FK_527EDB252CF16895 FOREIGN KEY (grid_id) REFERENCES grid (uuid) ON DELETE CASCADE'
        );

        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB25A76ED395');
        $this->addSql(
            'ALTER TABLE task ADD CONSTRAINT FK_527EDB25A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE'
        );

        // Update color FK to CASCADE
        $this->addSql('ALTER TABLE color DROP FOREIGN KEY FK_665648E9A76ED395');
        $this->addSql(
            'ALTER TABLE color ADD CONSTRAINT FK_665648E9A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE'
        );

        // Update email_verification_token FK to CASCADE
        $this->addSql('ALTER TABLE email_verification_token DROP FOREIGN KEY FK_C4995C67A76ED395');
        $this->addSql(
            'ALTER TABLE email_verification_token ADD CONSTRAINT FK_C4995C67A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE'
        );

        // Update subscription FK to CASCADE
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D3A76ED395');
        $this->addSql(
            'ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D3A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE'
        );

        // Update usage_event FKs to CASCADE (if they exist)
        $this->addSql(
            '
            SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
                WHERE CONSTRAINT_SCHEMA = DATABASE() 
                AND TABLE_NAME = \'usage_event\' 
                AND CONSTRAINT_NAME = \'FK_B1606959A76ED395\' 
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\');
            SET @sql = IF(@fk_exists > 0, 
                \'ALTER TABLE usage_event DROP FOREIGN KEY FK_B1606959A76ED395\', 
                \'SELECT "FK does not exist" AS message\');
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
                AND CONSTRAINT_NAME = \'FK_B1606959A76ED395\' 
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\');
            SET @sql = IF(@fk_exists = 0, 
                \'ALTER TABLE usage_event ADD CONSTRAINT FK_B1606959A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE\', 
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
            SET @sql = IF(@fk_exists > 0, 
                \'ALTER TABLE usage_event DROP FOREIGN KEY FK_B16069598DB60186\', 
                \'SELECT "FK does not exist" AS message\');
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
                \'ALTER TABLE usage_event ADD CONSTRAINT FK_B16069598DB60186 FOREIGN KEY (task_id) REFERENCES task (uuid) ON DELETE CASCADE\', 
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
        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB25A76ED395');
        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB252CF16895');
        $this->addSql(
            'ALTER TABLE task ADD CONSTRAINT FK_527EDB25A76ED395 FOREIGN KEY (user_id) REFERENCES user (uuid)'
        );
        $this->addSql(
            'ALTER TABLE task ADD CONSTRAINT FK_527EDB252CF16895 FOREIGN KEY (grid_id) REFERENCES grid (uuid)'
        );
        $this->addSql('CREATE INDEX idx_task_uuid ON task (uuid)');
        $this->addSql('CREATE INDEX idx_user_uuid ON `user` (uuid)');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
