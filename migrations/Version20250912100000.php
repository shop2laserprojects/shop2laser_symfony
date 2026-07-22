<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

/**
 * Create color table and import existing colors
 */
final class Version20250912100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create color table and import existing colors from enum';
    }

    public function up(Schema $schema): void
    {
        // Create color table
        $this->addSql(
            'CREATE TABLE color (
            uuid VARCHAR(36) NOT NULL,
            user_id VARCHAR(36) DEFAULT NULL,
            code VARCHAR(10) NOT NULL,
            hex_value VARCHAR(7) NOT NULL,
            name VARCHAR(50) NOT NULL,
            is_vector TINYINT(1) DEFAULT 0 NOT NULL,
            speed INT DEFAULT NULL,
            power INT DEFAULT NULL,
            frequency INT DEFAULT NULL,
            resolution INT DEFAULT NULL,
            air_assist TINYINT(1) DEFAULT NULL,
            cycles INT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX IDX_665648E9A76ED395 (user_id),
            UNIQUE INDEX UNIQ_COLOR_CODE (code),
            PRIMARY KEY(uuid)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB'
        );

        $this->addSql(
            'ALTER TABLE color ADD CONSTRAINT FK_665648E9A76ED395 FOREIGN KEY (user_id) REFERENCES user (uuid)'
        );

        // Import existing colors as system colors (user_id = NULL)
        $colors = [
            ['00', '#000000', 'black'],
            ['01', '#0000ff', 'blue'],
            ['02', '#ff0000', 'red'],
            ['03', '#00e000', 'green'],
            ['04', '#d0d000', 'yellow'],
            ['05', '#ff8000', 'orange'],
            ['06', '#00e0e0', 'cyan'],
            ['07', '#ff00ff', 'magenta'],
            ['08', '#b4b4b4', 'light_gray'],
            ['09', '#0000a0', 'dark_blue'],
            ['10', '#a00000', 'dark_red'],
            ['11', '#00a000', 'dark_green'],
            ['12', '#a0a000', 'olive'],
            ['13', '#c08000', 'brown'],
            ['14', '#00a0ff', 'sky_blue'],
            ['15', '#a000a0', 'purple'],
            ['16', '#808080', 'gray'],
            ['17', '#7d87b9', 'steel_blue'],
            ['18', '#bb7784', 'rose'],
            ['19', '#4a6fe3', 'bright_blue'],
            ['20', '#d33f6a', 'pink_red'],
            ['21', '#8cd78c', 'soft_green'],
            ['22', '#f0b98d', 'light_orange'],
            ['23', '#f6c4e1', 'light_pink'],
            ['24', '#fa9ed4', 'bright_pink'],
            ['25', '#500a78', 'violet'],
            ['26', '#b45a00', 'dark_brown'],
            ['27', '#004754', 'teal'],
            ['28', '#86fa88', 'mint_green'],
            ['29', '#ffdb66', 'cream'],
            ['T1', '#f36926', 'template_1'],
            ['T2', '#0c96d9', 'template_2'],
        ];

        $now = date('Y-m-d H:i:s');

        foreach ($colors as $color) {
            $uuid = Uuid::v4()->toString();
            $this->addSql(
                'INSERT INTO color (uuid, code, hex_value, name, is_vector, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$uuid, $color[0], $color[1], $color[2], 0, $now, $now]
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE color');
    }
}
