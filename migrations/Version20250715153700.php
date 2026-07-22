<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add unique constraint for image name per user
 */
final class Version20250715153700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add unique constraint for image name per user';
    }

    public function up(Schema $schema): void
    {
        // First, fix duplicate image names before adding the constraint
        $this->addSql('
            UPDATE image i1
            JOIN (
                SELECT name, user_id, MIN(uuid) as keep_uuid
                FROM image 
                GROUP BY name, user_id 
                HAVING COUNT(*) > 1
            ) duplicates ON i1.name = duplicates.name AND i1.user_id = duplicates.user_id
            SET i1.name = CONCAT(i1.name, " (", 
                (SELECT COUNT(*) + 1 
                 FROM image i2 
                 WHERE i2.name = duplicates.name 
                 AND i2.user_id = duplicates.user_id 
                 AND i2.ctime < i1.ctime
                ), ")")
            WHERE i1.uuid != duplicates.keep_uuid
        ');
        
        // Now add unique constraint on name + user_id combination
        $this->addSql('ALTER TABLE image ADD CONSTRAINT UNIQ_C53D045F5E237E06E7927C74 UNIQUE (name, user_id)');
    }

    public function down(Schema $schema): void
    {
        // Remove unique constraint
        $this->addSql('ALTER TABLE image DROP INDEX UNIQ_C53D045F5E237E06E7927C74');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
