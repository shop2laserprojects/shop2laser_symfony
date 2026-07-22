<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251027220737 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB25A76ED395');
        $this->addSql('ALTER TABLE task DROP FOREIGN KEY FK_527EDB252CF16895');
        $this->addSql('DROP INDEX idx_task_uuid ON task');
        $this->addSql(
            'ALTER TABLE task ADD CONSTRAINT FK_527EDB25A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE'
        );
        $this->addSql(
            'ALTER TABLE task ADD CONSTRAINT FK_527EDB252CF16895 FOREIGN KEY (grid_id) REFERENCES grid (uuid) ON DELETE CASCADE'
        );
        $this->addSql(
            'ALTER TABLE usage_event CHANGE uuid uuid VARCHAR(36) NOT NULL, CHANGE user_id user_id VARCHAR(36) NOT NULL, CHANGE task_id task_id VARCHAR(36) NOT NULL'
        );
        $this->addSql(
            'ALTER TABLE usage_event ADD CONSTRAINT FK_B1606959A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)'
        );
        $this->addSql(
            'ALTER TABLE usage_event ADD CONSTRAINT FK_B16069598DB60186 FOREIGN KEY (task_id) REFERENCES task (uuid)'
        );
        $this->addSql('DROP INDEX idx_user_uuid ON user');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE usage_event DROP FOREIGN KEY FK_B1606959A76ED395');
        $this->addSql('ALTER TABLE usage_event DROP FOREIGN KEY FK_B16069598DB60186');
        $this->addSql(
            'ALTER TABLE usage_event CHANGE uuid uuid BINARY(16) NOT NULL COMMENT \'(DC2Type:uuid)\', CHANGE user_id user_id BINARY(16) NOT NULL COMMENT \'(DC2Type:uuid)\', CHANGE task_id task_id BINARY(16) NOT NULL COMMENT \'(DC2Type:uuid)\''
        );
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
