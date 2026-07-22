<?php

namespace App\Config;

class ApiServices
{
    public const AMAZON = 'amazon';
    public const EBAY = 'ebay';
    public const ETSY = 'etsy';
    public const SHOPWARE = 'shopware';
    public const SHOPIFY = 'shopify';

    public static function getAll(): array
    {
        return [
            self::AMAZON => [
                'name' => 'Amazon',
                'fields' => [
                    'username' => ['type' => 'text', 'label' => 'Seller ID'],
                    'password' => ['type' => 'password', 'label' => 'Secret Key'],
                    'region' => [
                        'type' => 'choice',
                        'label' => 'Region',
                        'choices' => [
                            'EU' => 'eu',
                            'US' => 'us',
                            'CA' => 'ca'
                        ]
                    ]
                ]
            ],

            self::EBAY => [
                'name' => 'eBay',
                'fields' => [
                    'username' => ['type' => 'text', 'label' => 'Client ID'],
                    'password' => ['type' => 'password', 'label' => 'Client Secret'],
                    'refresh_token' => ['type' => 'password', 'label' => 'Refresh Token']
                ]
            ],
            self::ETSY => [
                'name' => 'Etsy',
                'fields' => [
                    'username' => ['type' => 'text', 'label' => 'API Key'],
                    'password' => ['type' => 'password', 'label' => 'API Secret'],
                    'shop_id' => ['type' => 'text', 'label' => 'Shop ID']
                ]
            ],
            self::SHOPWARE => [
                'name' => 'Shopware',
                'fields' => [
                    'username' => ['type' => 'text', 'label' => 'API Key'],
                    'password' => ['type' => 'password', 'label' => 'API Secret'],
                    'url' => ['type' => 'text', 'label' => 'API-URL']
                ]
            ],
            self::SHOPIFY => [
                'name' => 'Shopify',
                'fields' => [
                    'url' => ['type' => 'text', 'label' => 'Shop URL'],
                    'token' => ['type' => 'password', 'label' => 'Access Token'],
                    'username' => ['type' => 'hidden', 'label' => 'Username'],
                    // Required by database, will be auto-filled with shop URL

                    // Seite 1
                    'gravur_field' => ['type' => 'text', 'label' => 'Seite 1: Gravurtext Feld'],
                    'font_field' => ['type' => 'text', 'label' => 'Seite 1: Schriftart Feld'],
                    'icon_field' => ['type' => 'text', 'label' => 'Seite 1: Icon Feld'],
                    'svg_code_field' => ['type' => 'text', 'label' => 'Seite 1: SVG Code Feld'],

                    // Seite 2
                    'gravur_field2' => ['type' => 'text', 'label' => 'Seite 2: Gravurtext Feld'],
                    'font_field2' => ['type' => 'text', 'label' => 'Seite 2: Schriftart Feld'],
                    'icon_field2' => ['type' => 'text', 'label' => 'Seite 2: Icon Feld'],
                    'svg_code_field2' => ['type' => 'text', 'label' => 'Seite 2: SVG Code Feld'],

                    // Seite 3
                    'gravur_field3' => ['type' => 'text', 'label' => 'Seite 3: Gravurtext Feld'],
                    'font_field3' => ['type' => 'text', 'label' => 'Seite 3: Schriftart Feld'],
                    'icon_field3' => ['type' => 'text', 'label' => 'Seite 3: Icon Feld'],
                    'svg_code_field3' => ['type' => 'text', 'label' => 'Seite 3: SVG Code Feld'],

                    // Seite 4
                    'gravur_field4' => ['type' => 'text', 'label' => 'Seite 4: Gravurtext Feld'],
                    'font_field4' => ['type' => 'text', 'label' => 'Seite 4: Schriftart Feld'],
                    'icon_field4' => ['type' => 'text', 'label' => 'Seite 4: Icon Feld'],
                    'svg_code_field4' => ['type' => 'text', 'label' => 'Seite 4: SVG Code Feld']
                ]
            ]
        ];
    }

    public static function getService(string $service): ?array
    {
        $services = self::getAll();
        return $services[$service] ?? null;
    }

    public static function getAvailableServices(): array
    {
        return [
            self::AMAZON => 'Amazon',
            self::EBAY => 'eBay',
            self::ETSY => 'Etsy',
            self::SHOPWARE => 'Shopware',
            self::SHOPIFY => 'Shopify',
        ];
    }
}
