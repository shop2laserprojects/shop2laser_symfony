<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250717105032 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add timezone field to user table and populate with default values based on billing country';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE image RENAME INDEX uniq_c53d045f5e237e06e7927c74 TO UNIQ_IMAGE_NAME_USER');
        $this->addSql('ALTER TABLE user ADD timezone VARCHAR(50) DEFAULT NULL');
        
        // Populate existing users with timezone based on their billing country
        $this->populateTimezones();
    }

    private function populateTimezones(): void
    {
        $countryTimezoneMap = [
            // Africa
            'DZ' => 'Africa/Algiers',
            'AO' => 'Africa/Luanda',
            'EG' => 'Africa/Cairo',
            'ET' => 'Africa/Addis_Ababa',
            'CI' => 'Africa/Abidjan',
            'GH' => 'Africa/Accra',
            'KE' => 'Africa/Nairobi',
            'MA' => 'Africa/Casablanca',
            'NG' => 'Africa/Lagos',
            'ZA' => 'Africa/Johannesburg',
            'TZ' => 'Africa/Dar_es_Salaam',
            'TN' => 'Africa/Tunis',
            'UG' => 'Africa/Kampala',

            // Asia
            'AE' => 'Asia/Dubai',
            'CN' => 'Asia/Shanghai',
            'IN' => 'Asia/Kolkata',
            'ID' => 'Asia/Jakarta',
            'IQ' => 'Asia/Baghdad',
            'IR' => 'Asia/Tehran',
            'IL' => 'Asia/Jerusalem',
            'JP' => 'Asia/Tokyo',
            'JO' => 'Asia/Amman',
            'KZ' => 'Asia/Almaty',
            'KR' => 'Asia/Seoul',
            'MY' => 'Asia/Kuala_Lumpur',
            'PH' => 'Asia/Manila',
            'QA' => 'Asia/Qatar',
            'RU' => 'Europe/Moscow',
            'SA' => 'Asia/Riyadh',
            'SG' => 'Asia/Singapore',
            'TH' => 'Asia/Bangkok',
            'TR' => 'Europe/Istanbul',
            'VN' => 'Asia/Ho_Chi_Minh',

            // Europe
            'AL' => 'Europe/Tirane',
            'AT' => 'Europe/Vienna',
            'BE' => 'Europe/Brussels',
            'BG' => 'Europe/Sofia',
            'CH' => 'Europe/Zurich',
            'CZ' => 'Europe/Prague',
            'DE' => 'Europe/Berlin',
            'DK' => 'Europe/Copenhagen',
            'EE' => 'Europe/Tallinn',
            'ES' => 'Europe/Madrid',
            'FI' => 'Europe/Helsinki',
            'FR' => 'Europe/Paris',
            'GB' => 'Europe/London',
            'GR' => 'Europe/Athens',
            'HR' => 'Europe/Zagreb',
            'HU' => 'Europe/Budapest',
            'IE' => 'Europe/Dublin',
            'IT' => 'Europe/Rome',
            'LT' => 'Europe/Vilnius',
            'LU' => 'Europe/Luxembourg',
            'LV' => 'Europe/Riga',
            'NL' => 'Europe/Amsterdam',
            'NO' => 'Europe/Oslo',
            'PL' => 'Europe/Warsaw',
            'PT' => 'Europe/Lisbon',
            'RO' => 'Europe/Bucharest',
            'SE' => 'Europe/Stockholm',
            'SI' => 'Europe/Ljubljana',
            'SK' => 'Europe/Bratislava',

            // North America
            'BS' => 'America/Nassau',
            'CA' => 'America/Toronto',
            'CR' => 'America/Costa_Rica',
            'CU' => 'America/Havana',
            'DO' => 'America/Santo_Domingo',
            'GT' => 'America/Guatemala',
            'HN' => 'America/Tegucigalpa',
            'JM' => 'America/Jamaica',
            'MX' => 'America/Mexico_City',
            'PA' => 'America/Panama',
            'US' => 'America/New_York',

            // South America
            'AR' => 'America/Argentina/Buenos_Aires',
            'BO' => 'America/La_Paz',
            'BR' => 'America/Sao_Paulo',
            'CL' => 'America/Santiago',
            'CO' => 'America/Bogota',
            'EC' => 'America/Guayaquil',
            'PE' => 'America/Lima',
            'PY' => 'America/Asuncion',
            'UY' => 'America/Montevideo',
            'VE' => 'America/Caracas',

            // Oceania
            'AU' => 'Australia/Sydney',
            'FJ' => 'Pacific/Fiji',
            'NZ' => 'Pacific/Auckland',
            'PG' => 'Pacific/Port_Moresby',
            'WS' => 'Pacific/Apia'
        ];

        foreach ($countryTimezoneMap as $country => $timezone) {
            $this->addSql(
                'UPDATE user SET timezone = ? WHERE billing_country = ? AND timezone IS NULL',
                [$timezone, $country]
            );
        }

        // Set UTC for users without a billing country or with unknown countries
        $this->addSql('UPDATE user SET timezone = "UTC" WHERE timezone IS NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE `user` DROP timezone');
        $this->addSql('ALTER TABLE image RENAME INDEX uniq_image_name_user TO UNIQ_C53D045F5E237E06E7927C74');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
