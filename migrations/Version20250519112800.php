<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add isVerified field to User entity
 */
final class Version20250519112800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add isVerified field to User entity';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` ADD is_verified TINYINT(1) NOT NULL DEFAULT 0');
        
        // Set existing users as verified
        $this->addSql('UPDATE `user` SET is_verified = 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP COLUMN is_verified');
    }
}
