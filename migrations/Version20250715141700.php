<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migrate existing external_id and external_article_number data to ProductChannel table
 */
final class Version20250715141700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Migrate existing external_id and external_article_number data to ProductChannel table';
    }

    public function up(Schema $schema): void
    {
        // Check if external_id column exists before migrating
        $connection = $this->connection;
        
        // Check if external_id column exists
        $columnExists = $connection->fetchOne("
            SELECT COUNT(*) 
            FROM information_schema.columns 
            WHERE table_name = 'product' 
            AND column_name = 'external_id'
            AND table_schema = DATABASE()
        ");
        
        if ($columnExists > 0) {
            // Migrate existing external data to ProductChannel
            $this->addSql("
                INSERT INTO product_channel (uuid, product_id, channel, external_id, external_article_number)
                SELECT 
                    CONCAT('legacy-', UUID()) as uuid,
                    p.uuid as product_id,
                    'legacy' as channel,
                    p.external_id,
                    p.external_article_number
                FROM product p 
                WHERE p.external_id IS NOT NULL 
                AND p.external_id != ''
                AND p.product_type = 'external'
                AND NOT EXISTS (
                    SELECT 1 FROM product_channel pc 
                    WHERE pc.product_id = p.uuid 
                    AND pc.external_id = p.external_id
                )
            ");
        } else {
            // Columns don't exist, skip migration
            $this->write('Skipping migration: external_id and external_article_number columns do not exist');
        }
    }

    public function down(Schema $schema): void
    {
        // Remove legacy ProductChannels
        $this->addSql("DELETE FROM product_channel WHERE channel = 'legacy'");
    }
}
