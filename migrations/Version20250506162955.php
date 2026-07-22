<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add firstName and lastName fields to User entity
 */
final class Version20250506162955 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add firstName and lastName fields to User entity';
    }

    public function up(Schema $schema): void
    {
        // Add firstName and lastName columns to user table
        $this->addSql('ALTER TABLE `user` ADD first_name VARCHAR(255) DEFAULT NULL, ADD last_name VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // Remove firstName and lastName columns from user table
        $this->addSql('ALTER TABLE `user` DROP first_name, DROP last_name');
    }
}
