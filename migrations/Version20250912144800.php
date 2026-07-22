<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add isSystem field to colors and make user_id required.
 * Each user gets their own set of standard colors.
 */
final class Version20250912144800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add isSystem field to colors and make user_id required';
    }

    public function up(Schema $schema): void
    {
        // Add isSystem column
        $this->addSql('ALTER TABLE color ADD is_system TINYINT(1) DEFAULT 0 NOT NULL');

        // Drop the old unique constraint on code only
        $this->addSql('DROP INDEX UNIQ_COLOR_CODE ON color');

        // Create new unique constraint on code + user_id
        $this->addSql('CREATE UNIQUE INDEX UNIQ_COLOR_CODE_USER ON color (code, user_id)');

        // Get all existing users to create colors for them
        $users = $this->connection->fetchAllAssociative('SELECT uuid FROM user');

        if (count($users) > 0) {
            // Get all existing colors (they are currently without user_id)
            $existingColors = $this->connection->fetchAllAssociative('SELECT * FROM color WHERE user_id IS NULL');

            // Delete existing colors without user_id
            $this->addSql('DELETE FROM color WHERE user_id IS NULL');

            // Standard colors that should be created for each user
            $standardColors = [
                ['00', '#000000', 'black', 1, 100, 10, 5000, 0, 0, 1],
                ['01', '#0000ff', 'blue', 1, 100, 10, 5000, 0, 0, 1],
                ['02', '#ff0000', 'red', 1, 100, 10, 5000, 0, 0, 1],
                ['03', '#00e000', 'green', 1, 100, 10, 5000, 0, 0, 1],
                ['04', '#d0d000', 'yellow', 1, 100, 10, 5000, 0, 0, 1],
                ['05', '#ff8000', 'orange', 1, 100, 10, 5000, 0, 0, 1],
                ['06', '#00e0e0', 'cyan', 1, 100, 10, 5000, 0, 0, 1],
                ['07', '#ff00ff', 'magenta', 1, 100, 10, 5000, 0, 0, 1],
                ['08', '#b4b4b4', 'light_gray', 1, 100, 10, 5000, 0, 0, 1],
                ['09', '#0000a0', 'dark_blue', 1, 100, 10, 5000, 0, 0, 1],
                ['10', '#a00000', 'dark_red', 1, 100, 10, 5000, 0, 0, 1],
                ['11', '#00a000', 'dark_green', 1, 100, 10, 5000, 0, 0, 1],
                ['12', '#a0a000', 'olive', 1, 100, 10, 5000, 0, 0, 1],
                ['13', '#c08000', 'brown', 1, 100, 10, 5000, 0, 0, 1],
                ['14', '#00a0ff', 'sky_blue', 1, 100, 10, 5000, 0, 0, 1],
                ['15', '#a000a0', 'purple', 1, 100, 10, 5000, 0, 0, 1],
                ['16', '#808080', 'gray', 1, 100, 10, 5000, 0, 0, 1],
                ['17', '#7d87b9', 'steel_blue', 1, 100, 10, 5000, 0, 0, 1],
                ['18', '#bb7784', 'rose', 1, 100, 10, 5000, 0, 0, 1],
                ['19', '#4a6fe3', 'bright_blue', 1, 100, 10, 5000, 0, 0, 1],
                ['20', '#d33f6a', 'pink_red', 1, 100, 10, 5000, 0, 0, 1],
                ['21', '#8cd78c', 'soft_green', 1, 100, 10, 5000, 0, 0, 1],
                ['22', '#f0b98d', 'light_orange', 1, 100, 10, 5000, 0, 0, 1],
                ['23', '#f6c4e1', 'light_pink', 1, 100, 10, 5000, 0, 0, 1],
                ['24', '#fa9ed4', 'bright_pink', 1, 100, 10, 5000, 0, 0, 1],
                ['25', '#500a78', 'violet', 1, 100, 10, 5000, 0, 0, 1],
                ['26', '#b45a00', 'dark_brown', 1, 100, 10, 5000, 0, 0, 1],
                ['27', '#004754', 'teal', 1, 100, 10, 5000, 0, 0, 1],
                ['28', '#86fa88', 'mint_green', 1, 100, 10, 5000, 0, 0, 1],
                ['29', '#ffdb66', 'cream', 1, 100, 10, 5000, 0, 0, 1],
                ['T1', '#f36926', 't1', 1, 100, 10, 5000, 0, 0, 1],
                ['T2', '#0c96d9', 't2', 1, 100, 10, 5000, 0, 0, 1],
            ];

            // Create standard colors for each user
            foreach ($users as $user) {
                foreach ($standardColors as $color) {
                    $uuid = sprintf(
                        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                        mt_rand(0, 0xffff),
                        mt_rand(0, 0xffff),
                        mt_rand(0, 0xffff),
                        mt_rand(0, 0x0fff) | 0x4000,
                        mt_rand(0, 0x3fff) | 0x8000,
                        mt_rand(0, 0xffff),
                        mt_rand(0, 0xffff),
                        mt_rand(0, 0xffff)
                    );

                    $this->addSql(
                        'INSERT INTO color (uuid, code, hex_value, name, is_vector, speed, power, frequency, resolution, air_assist, cycles, is_system, user_id, created_at, updated_at) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), NOW())',
                        [
                            $uuid,
                            $color[0], // code
                            $color[1], // hex_value
                            $color[2], // name
                            $color[3], // is_vector
                            $color[4], // speed
                            $color[5], // power
                            $color[6], // frequency
                            500,       // resolution (default)
                            $color[8], // air_assist
                            $color[9], // cycles
                            $user['uuid']
                        ]
                    );
                }
            }
        }

        // Only make user_id NOT NULL if we have users
        if (count($users) > 0) {
            $this->addSql('ALTER TABLE color MODIFY user_id VARCHAR(36) NOT NULL');
        } else {
            // Skip making user_id NOT NULL for empty databases (epilog scenario)
            $this->write(
                'No users found - keeping user_id nullable. It will be set to NOT NULL when users are created.'
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Drop the new unique constraint
        $this->addSql('DROP INDEX UNIQ_COLOR_CODE_USER ON color');

        // Recreate the old unique constraint on code only
        $this->addSql('CREATE UNIQUE INDEX UNIQ_COLOR_CODE ON color (code)');

        // Make user_id nullable again
        $this->addSql('ALTER TABLE color MODIFY user_id VARCHAR(36) DEFAULT NULL');

        // Remove isSystem column
        $this->addSql('ALTER TABLE color DROP is_system');
    }
}
