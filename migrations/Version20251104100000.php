<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Recreate stripe_webhook_events table for idempotency
 */
final class Version20251104100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recreate stripe_webhook_events table for webhook idempotency checks';
    }

    public function up(Schema $schema): void
    {
        // Recreate the stripe_webhook_events table
        $this->addSql(
            'CREATE TABLE stripe_webhook_events (
            event_id VARCHAR(255) NOT NULL PRIMARY KEY,
            processed_at DATETIME NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_processed_at (processed_at)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB'
        );
    }

    public function down(Schema $schema): void
    {
        // Drop the stripe_webhook_events table
        $this->addSql('DROP TABLE stripe_webhook_events');
    }
}
