<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20251105123510 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE stripe_webhook_events DROP created_at');
        $this->addSql(
            'ALTER TABLE user DROP billing_street, DROP billing_zip_code, DROP billing_city, DROP vat_id, DROP first_name, DROP last_name, DROP billing_email_address, DROP billing_state, DROP billing_address_line2, DROP is_business_customer, DROP us_tax_id'
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE stripe_webhook_events ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP');
        $this->addSql(
            'ALTER TABLE `user` ADD billing_street VARCHAR(255) DEFAULT NULL, ADD billing_zip_code VARCHAR(10) DEFAULT NULL, ADD billing_city VARCHAR(255) DEFAULT NULL, ADD vat_id VARCHAR(30) DEFAULT NULL, ADD first_name VARCHAR(255) DEFAULT NULL, ADD last_name VARCHAR(255) DEFAULT NULL, ADD billing_email_address VARCHAR(255) DEFAULT NULL, ADD billing_state VARCHAR(255) DEFAULT NULL, ADD billing_address_line2 VARCHAR(255) DEFAULT NULL, ADD is_business_customer TINYINT(1) DEFAULT 0 NOT NULL, ADD us_tax_id VARCHAR(20) DEFAULT NULL'
        );
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
