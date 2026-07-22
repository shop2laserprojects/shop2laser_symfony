<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250715131815 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove deprecated external_id and external_article_number columns from product table (data migrated to product_channel)';
    }

    public function up(Schema $schema): void
    {
        // Check if columns exist before dropping them
        $connection = $this->connection;
        
        $externalIdExists = $connection->fetchOne("
            SELECT COUNT(*) 
            FROM information_schema.columns 
            WHERE table_name = 'product' 
            AND column_name = 'external_id'
            AND table_schema = DATABASE()
        ");
        
        $externalArticleNumberExists = $connection->fetchOne("
            SELECT COUNT(*) 
            FROM information_schema.columns 
            WHERE table_name = 'product' 
            AND column_name = 'external_article_number'
            AND table_schema = DATABASE()
        ");
        
        if ($externalIdExists > 0 && $externalArticleNumberExists > 0) {
            $this->addSql('ALTER TABLE product DROP external_id, DROP external_article_number');
        } elseif ($externalIdExists > 0) {
            $this->addSql('ALTER TABLE product DROP external_id');
        } elseif ($externalArticleNumberExists > 0) {
            $this->addSql('ALTER TABLE product DROP external_article_number');
        } else {
            $this->write('Skipping: external_id and external_article_number columns do not exist');
        }
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product ADD external_id VARCHAR(255) DEFAULT NULL, ADD external_article_number VARCHAR(255) DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
