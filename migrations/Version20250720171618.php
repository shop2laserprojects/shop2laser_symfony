<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250720171618 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create font table for user-uploaded fonts';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE font (uuid VARCHAR(36) NOT NULL, user_id VARCHAR(36) NOT NULL, name VARCHAR(255) NOT NULL, filename VARCHAR(255) NOT NULL, ctime DATETIME NOT NULL, mtime DATETIME NOT NULL, preserve_original_color TINYINT(1) DEFAULT 1 NOT NULL, INDEX IDX_D09408D2A76ED395 (user_id), UNIQUE INDEX UNIQ_FONT_NAME_USER (name, user_id), PRIMARY KEY(uuid)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE font ADD CONSTRAINT FK_D09408D2A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (uuid)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE font DROP FOREIGN KEY FK_D09408D2A76ED395');
        $this->addSql('DROP TABLE font');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
