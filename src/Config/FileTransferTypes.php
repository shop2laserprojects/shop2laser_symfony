<?php

namespace App\Config;

class FileTransferTypes
{
    public const FTPS = 'ftps';
    public const WEBDAV = 'webdav';

    public static function getAll(): array
    {
        return [
            self::FTPS => [
                'name' => 'FTPS',
                'fields' => [
                    'server' => ['type' => 'text', 'label' => 'FTPS-Server'],
                    'username' => ['type' => 'text', 'label' => 'Benutzername'],
                    'password' => ['type' => 'password', 'label' => 'Passwort'],
                    'basePath' => ['type' => 'text', 'label' => 'Basis-Pfad']
                ]
            ],
            self::WEBDAV => [
                'name' => 'WebDAV',
                'fields' => [
                    'server' => ['type' => 'text', 'label' => 'WebDAV-URL'],
                    'username' => ['type' => 'text', 'label' => 'Benutzername'],
                    'password' => ['type' => 'password', 'label' => 'Passwort'],
                    'basePath' => ['type' => 'text', 'label' => 'Basis-Pfad']
                ]
            ]
        ];
    }

    public static function getType(string $type): ?array
    {
        $types = self::getAll();
        return $types[$type] ?? null;
    }

    public static function getAvailableTypes(): array
    {
        return [
            self::FTPS => 'FTPS',
            self::WEBDAV => 'WebDAV'
        ];
    }
}
