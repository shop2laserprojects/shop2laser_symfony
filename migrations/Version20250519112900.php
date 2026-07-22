<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create EmailVerificationToken table
 */
final class Version20250519112900 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create EmailVerificationToken table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE email_verification_token (
            uuid VARCHAR(36) NOT NULL,
            user_id VARCHAR(36) NOT NULL,
            token VARCHAR(255) NOT NULL,
            expires_at DATETIME NOT NULL,
            PRIMARY KEY(uuid),
            INDEX IDX_EMAIL_VERIFICATION_USER (user_id),
            CONSTRAINT FK_EMAIL_VERIFICATION_USER FOREIGN KEY (user_id) REFERENCES `user` (uuid) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE email_verification_token');
    }
}
