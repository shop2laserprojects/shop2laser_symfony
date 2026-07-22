<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Creates the api_service_access table for the subscription-based API access control
 */
final class Version20250522140700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Creates api_service_access table for subscription-based API access control';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE api_service_access (
            uuid VARCHAR(36) NOT NULL,
            user_id VARCHAR(36) NOT NULL,
            service VARCHAR(50) NOT NULL, 
            access_reason VARCHAR(50) NOT NULL,
            expires_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY(uuid),
            CONSTRAINT FK_API_SERVICE_ACCESS_USER FOREIGN KEY (user_id) REFERENCES user (uuid) ON DELETE CASCADE
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        
        $this->addSql('CREATE INDEX IDX_API_SERVICE_ACCESS_USER_ID ON api_service_access (user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE api_service_access');
    }
}
