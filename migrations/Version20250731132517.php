<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250731132517 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'ALTER TABLE order_position DROP text, DROP color, DROP font, DROP size, DROP icon, DROP quantity'
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(
            'ALTER TABLE order_position ADD text LONGTEXT DEFAULT NULL, ADD color VARCHAR(255) DEFAULT NULL, ADD font VARCHAR(255) DEFAULT NULL, ADD size VARCHAR(255) DEFAULT NULL, ADD icon VARCHAR(255) DEFAULT NULL, ADD quantity INT DEFAULT NULL'
        );
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
