<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250506172300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create coupon table for registration form';
    }

    public function up(Schema $schema): void
    {
        // Create coupon table
        $this->addSql('CREATE TABLE coupon (
            uuid VARCHAR(36) NOT NULL, 
            code VARCHAR(50) NOT NULL, 
            description LONGTEXT DEFAULT NULL, 
            is_active TINYINT(1) NOT NULL, 
            valid_until DATETIME DEFAULT NULL, 
            ctime DATETIME NOT NULL, 
            mtime DATETIME NOT NULL, 
            usage_limit INT DEFAULT NULL, 
            usage_count INT NOT NULL, 
            subscription_plan VARCHAR(255) DEFAULT NULL, 
            PRIMARY KEY(uuid)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        
        $this->addSql('CREATE UNIQUE INDEX UNIQ_64BF3F0277153098 ON coupon (code)');
    }

    public function down(Schema $schema): void
    {
        // Drop coupon table
        $this->addSql('DROP TABLE coupon');
    }
}
