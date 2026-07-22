<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250718133904 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE email_change_request (id INT AUTO_INCREMENT NOT NULL, user_uuid VARCHAR(36) NOT NULL, old_email VARCHAR(255) NOT NULL, new_email VARCHAR(255) NOT NULL, token VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, old_email_confirmed TINYINT(1) DEFAULT 0 NOT NULL, new_email_confirmed TINYINT(1) DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_136F31FFABFE1C6F (user_uuid), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE email_change_request ADD CONSTRAINT FK_136F31FFABFE1C6F FOREIGN KEY (user_uuid) REFERENCES `user` (uuid)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE email_change_request DROP FOREIGN KEY FK_136F31FFABFE1C6F');
        $this->addSql('DROP TABLE email_change_request');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
