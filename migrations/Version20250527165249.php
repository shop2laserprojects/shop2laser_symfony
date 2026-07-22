<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250527165249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE order_position ADD quantity INT DEFAULT NULL, ADD title VARCHAR(255) DEFAULT NULL, ADD price DOUBLE PRECISION DEFAULT NULL, ADD sku VARCHAR(255) DEFAULT NULL, ADD external_reference VARCHAR(255) DEFAULT NULL, ADD external_product_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE product CHANGE external_id external_id BIGINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE product CHANGE external_id external_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE order_position DROP quantity, DROP title, DROP price, DROP sku, DROP external_reference, DROP external_product_id');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
