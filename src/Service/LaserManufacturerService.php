<?php

namespace App\Service;

class LaserManufacturerService
{
    private const MANUFACTURERS = [
        'omtech' => [
            'name' => 'Omtech',
            'logo' => 'laser-manufacturers/omtech.svg',
            'models' => [
                // Desktop-Serie
                'k40-plus' => [
                    'name' => 'K40 Plus (40 W)',
                    'width' => 300,
                    'height' => 200,
                ],
                'polar-350' => [
                    'name' => 'Polar Laser (50 W)',
                    'width' => 510,
                    'height' => 300,
                ],
                'polar-plus' => [
                    'name' => 'Polar Plus (55 W)',
                    'width' => 510,
                    'height' => 300,
                ],

                // Turbo-Serie (50–90W)
                'turbo-535' => [
                    'name' => 'Turbo-535 (50 W)',
                    'width' => 500,
                    'height' => 300,
                ],
                'turbo-646' => [
                    'name' => 'Turbo-646 (60 W)',
                    'width' => 600,
                    'height' => 400,
                ],
                'turbo-756' => [
                    'name' => 'Turbo-756 (60 W)',
                    'width' => 700,
                    'height' => 500,
                ],
                'turbo-747' => [
                    'name' => 'Turbo-747 (70 W)',
                    'width' => 750,
                    'height' => 400,
                ],
                'turbo-758' => [
                    'name' => 'Turbo-758 (90 W)',
                    'width' => 700,
                    'height' => 500,
                ],
                'turbo-968' => [
                    'name' => 'Turbo-968 (90 W)',
                    'width' => 900,
                    'height' => 600,
                ],

                // Max-Serie (100–150W)
                'max-750' => [
                    'name' => 'Max-750 (100 W)',
                    'width' => 700,
                    'height' => 500,
                ],
                'max-1060r' => [
                    'name' => 'Max-1060R (100 W)',
                    'width' => 1000,
                    'height' => 600,
                ],
                'max-1060' => [
                    'name' => 'Max-1060 (100 W)',
                    'width' => 1000,
                    'height' => 600,
                ],
                'max-1393' => [
                    'name' => 'Max-1393 (130 W)',
                    'width' => 1300,
                    'height' => 900,
                ],
                'max-1493' => [
                    'name' => 'Max-1493 (130 W)',
                    'width' => 1400,
                    'height' => 900,
                ],
                'max-1615' => [
                    'name' => 'Max-1615 (150 W)',
                    'width' => 1600,
                    'height' => 1000,
                ],

                // Pronto-Serie (90–150W)
                'pronto-40' => [
                    'name' => 'Pronto-40 (90 W)',
                    'width' => 900,
                    'height' => 600,
                ],
                'pronto-45' => [
                    'name' => 'Pronto-45 (100 W)',
                    'width' => 1000,
                    'height' => 600,
                ],
                'pronto-60' => [
                    'name' => 'Pronto-60 (130 W)',
                    'width' => 1300,
                    'height' => 900,
                ],
                'pronto-75' => [
                    'name' => 'Pronto-75 (150 W)',
                    'width' => 1600,
                    'height' => 1000,
                ],

                // Faserlaser-Serie
                'f-20' => [
                    'name' => 'F-20 (20 W Fiber)',
                    'width' => 110,
                    'height' => 110,
                ],
                'f-30' => [
                    'name' => 'F-30 (30 W Fiber)',
                    'width' => 175,
                    'height' => 175,
                ],
                'f-50' => [
                    'name' => 'F-50 (50 W Fiber)',
                    'width' => 200,
                    'height' => 200,
                ],

                // MOPA-Serie
                'm-30' => [
                    'name' => 'M-30 (30 W MOPA)',
                    'width' => 175,
                    'height' => 175,
                ],
                'm-60' => [
                    'name' => 'M-60 (60 W MOPA)',
                    'width' => 175,
                    'height' => 175,
                ],

                // FC-Serie (Faserlaser Cutter, Großformat)
                'fc-series' => [
                    'name' => 'FC-Series (Fiber Cutter)',
                    'width' => 3000,
                    'height' => 1500,
                ],
            ],
        ],
        'epilog' => [
            'name' => 'Epilog',
            'logo' => 'laser-manufacturers/epilog.svg',
            'models' => [
                // Processes / Pro Serie
                'pro24' => [
                    'name' => 'Fusion Pro 24',
                    'width' => 610,
                    'height' => 610,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'pro32' => [
                    'name' => 'Fusion Pro 32',
                    'width' => 812,
                    'height' => 508,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'pro36' => [
                    'name' => 'Fusion Pro 36',
                    'width' => 914,
                    'height' => 610,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'pro48' => [
                    'name' => 'Fusion Pro 48',
                    'width' => 1219,
                    'height' => 914,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],

                // Edge Serie
                'edge12' => [
                    'name' => 'Fusion Edge 12',
                    'width' => 610,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'edge24' => [
                    'name' => 'Fusion Edge 24',
                    'width' => 610,
                    'height' => 610,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'edge36' => [
                    'name' => 'Fusion Edge 36',
                    'width' => 914,
                    'height' => 610,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],

                // Maker Serie
                'maker12' => [
                    'name' => 'Fusion Maker 12',
                    'width' => 610,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'maker24' => [
                    'name' => 'Fusion Maker 24',
                    'width' => 610,
                    'height' => 610,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'maker36' => [
                    'name' => 'Fusion Maker 36',
                    'width' => 914,
                    'height' => 610,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],

                // G100 Serie
                'g100_4x4' => [
                    'name' => 'G100 4x4',
                    'width' => 1219,
                    'height' => 1219,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],
                'g100_6x6' => [
                    'name' => 'G100 6x6',
                    'width' => 1828,
                    'height' => 1828,
                    'epilogPrintApiSupport' => 'full',
                    'epilogPrintApiGenerator' => 'Processes',
                ],

                // G2
                'g2' => [
                    'name' => 'G2',
                    'width' => 610,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'G2',
                ],

                // Original Fusion Serie
                'fusion32_m2' => [
                    'name' => 'Fusion 32 M2',
                    'width' => 812,
                    'height' => 508,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Fusion',
                ],
                'fusion40_m2' => [
                    'name' => 'Fusion 40 M2',
                    'width' => 1016,
                    'height' => 711,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Fusion',
                ],
                'fusion32' => [
                    'name' => 'Fusion 32',
                    'width' => 812,
                    'height' => 508,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Fusion',
                ],
                'fusion32_fibermark' => [
                    'name' => 'Fusion 32 FiberMark',
                    'width' => 812,
                    'height' => 508,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Fusion',
                ],
                'fusion40' => [
                    'name' => 'Fusion 40',
                    'width' => 1016,
                    'height' => 711,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Fusion',
                ],

                // Legacy Serie
                'fibermark24' => [
                    'name' => 'FiberMark 24',
                    'width' => 610,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
                'fibermark24_s2' => [
                    'name' => 'FiberMark 24 S2',
                    'width' => 610,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
                'zing16' => [
                    'name' => 'Zing 16',
                    'width' => 406,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
                'zing24' => [
                    'name' => 'Zing 24',
                    'width' => 610,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
                'helix24' => [
                    'name' => 'Helix 24',
                    'width' => 610,
                    'height' => 457,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
                'mini18' => [
                    'name' => 'Mini 18',
                    'width' => 457,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
                'mini24' => [
                    'name' => 'Mini 24',
                    'width' => 610,
                    'height' => 305,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
                'ext36' => [
                    'name' => 'EXT 36',
                    'width' => 914,
                    'height' => 610,
                    'epilogPrintApiSupport' => 'partial',
                    'epilogPrintApiGenerator' => 'Legacy',
                ],
            ],
        ],

        'xtool' => [
            'name' => 'xTool',
            'logo' => 'laser-manufacturers/xtool.svg',
            'models' => [
                'd1' => [
                    'name' => 'D1',
                    'width' => 432,
                    'height' => 406,
                ],
                'd1-pro' => [
                    'name' => 'D1 Pro',
                    'width' => 432,
                    'height' => 406,
                ],
                'p2' => [
                    'name' => 'P2',
                    'width' => 600,
                    'height' => 400,
                ],
                'm1' => [
                    'name' => 'M1',
                    'width' => 380,
                    'height' => 300,
                ],
                's1' => [
                    'name' => 'S1',
                    'width' => 400,
                    'height' => 400,
                ],
            ],
        ],
        'glowforge' => [
            'name' => 'Glowforge',
            'logo' => 'laser-manufacturers/glowforge.svg',
            'models' => [
                'basic' => [
                    'name' => 'Basic',
                    'width' => 495,
                    'height' => 279,
                ],
                'pro' => [
                    'name' => 'Pro',
                    'width' => 495,
                    'height' => 279,
                ],
                'aura' => [
                    'name' => 'Aura',
                    'width' => 305,
                    'height' => 305,
                ],
            ],
        ],
        'trotec' => [
            'name' => 'Trotec',
            'logo' => 'laser-manufacturers/trotec.svg',
            'models' => [
                'speedy100' => [
                    'name' => 'Speedy 100',
                    'width' => 610,
                    'height' => 305,
                ],
                'speedy300' => [
                    'name' => 'Speedy 300',
                    'width' => 726,
                    'height' => 432,
                ],
                'speedy400' => [
                    'name' => 'Speedy 400',
                    'width' => 1000,
                    'height' => 610,
                ],
            ],
        ],
        'universal-laser' => [
            'name' => 'Universal Laser',
            'logo' => 'laser-manufacturers/universal-laser.svg',
            'models' => [
                'vls230' => [
                    'name' => 'VLS2.30',
                    'width' => 610,
                    'height' => 305,
                ],
                'vls330' => [
                    'name' => 'VLS3.30',
                    'width' => 610,
                    'height' => 305,
                ],
                'vls460' => [
                    'name' => 'VLS4.60',
                    'width' => 1219,
                    'height' => 610,
                ],
            ],
        ],
        'boss-laser' => [
            'name' => 'Boss Laser',
            'logo' => 'laser-manufacturers/boss-laser.svg',
            'models' => [
                'ls1416' => [
                    'name' => 'LS-1416',
                    'width' => 355,
                    'height' => 406,
                ],
                'ls1630' => [
                    'name' => 'LS-1630',
                    'width' => 406,
                    'height' => 762,
                ],
                'ls2436' => [
                    'name' => 'LS-2436',
                    'width' => 610,
                    'height' => 914,
                ],
            ],
        ],
        'thunder-laser' => [
            'name' => 'Thunder Laser',
            'logo' => 'laser-manufacturers/thunder-laser.svg',
            'models' => [
                'nova24' => [
                    'name' => 'Nova 24',
                    'width' => 610,
                    'height' => 610,
                ],
                'nova35' => [
                    'name' => 'Nova 35',
                    'width' => 900,
                    'height' => 600,
                ],
                'nova51' => [
                    'name' => 'Nova 51',
                    'width' => 1300,
                    'height' => 900,
                ],
            ],
        ],
        'can-cam' => [
            'name' => 'CanCam',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'cubiio-two' => [
            'name' => 'Cubiio 2',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'fabkit' => [
            'name' => 'FabKit',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'gerbil-stm' => [
            'name' => 'Gerbil-STM',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'grbl' => [
            'name' => 'GRBL',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'grbl-lpc' => [
            'name' => 'GRBL-LPC',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'grbl-m3' => [
            'name' => 'GRBL-M3',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'ilaser' => [
            'name' => 'iLaser',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'jczfiber' => [
            'name' => 'JCZFiber',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'linuxcnc' => [
            'name' => 'LinuxCNC',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'marlin' => [
            'name' => 'Marlin',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'ruida' => [
            'name' => 'Ruida',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'smoothieware' => [
            'name' => 'Smoothieware',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'snapmaker' => [
            'name' => 'SnapMaker',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'topwisdom' => [
            'name' => 'TopWisdom',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
        'trocen-awc' => [
            'name' => 'Trocen-AWC',
            'logo' => '',
            'models' => [
                'nomodel' => [
                    'name' => 'Standard Model',
                    'width' => 500,
                    'height' => 500,
                ],
            ],
        ],
    ];

    /**
     * Gibt alle verfügbaren Hersteller zurück
     */
    public function getManufacturers(): array
    {
        $manufacturers = [];
        foreach (self::MANUFACTURERS as $key => $data) {
            $manufacturers[$key] = [
                'key' => $key,
                'name' => $data['name'],
                'logo' => $data['logo'],
            ];
        }
        return $manufacturers;
    }

    /**
     * Gibt die Hersteller als Choices für Symfony Forms zurück
     */
    public function getManufacturerChoices(): array
    {
        $choices = [];
        foreach (self::MANUFACTURERS as $key => $data) {
            $choices[$data['name']] = $key;
        }
        return $choices;
    }

    /**
     * Gibt alle Modelle für einen bestimmten Hersteller zurück
     */
    public function getModelsForManufacturer(string $manufacturer): array
    {
        if (!isset(self::MANUFACTURERS[$manufacturer])) {
            return [];
        }

        $models = [];
        foreach (self::MANUFACTURERS[$manufacturer]['models'] as $key => $data) {
            $models[$key] = [
                'key' => $key,
                'name' => $data['name'],
                'width' => $data['width'],
                'height' => $data['height'],
            ];
        }
        return $models;
    }

    /**
     * Gibt die Modelle als Choices für Symfony Forms zurück
     */
    public function getModelChoicesForManufacturer(string $manufacturer): array
    {
        if (!isset(self::MANUFACTURERS[$manufacturer])) {
            return [];
        }

        $choices = [];
        foreach (self::MANUFACTURERS[$manufacturer]['models'] as $key => $data) {
            $choices[$data['name']] = $key;
        }
        return $choices;
    }

    /**
     * Gibt die Abmessungen für ein bestimmtes Modell zurück
     */
    public function getDimensionsForModel(string $manufacturer, string $model): ?array
    {
        if (!isset(self::MANUFACTURERS[$manufacturer]['models'][$model])) {
            return null;
        }

        $modelData = self::MANUFACTURERS[$manufacturer]['models'][$model];
        return [
            'width' => $modelData['width'],
            'height' => $modelData['height'],
        ];
    }

    /**
     * Gibt Hersteller-Informationen zurück
     */
    public function getManufacturerInfo(string $manufacturer): ?array
    {
        if (!isset(self::MANUFACTURERS[$manufacturer])) {
            return null;
        }

        return [
            'key' => $manufacturer,
            'name' => self::MANUFACTURERS[$manufacturer]['name'],
            'logo' => self::MANUFACTURERS[$manufacturer]['logo'],
        ];
    }

    /**
     * Prüft ob ein Hersteller existiert
     */
    public function manufacturerExists(string $manufacturer): bool
    {
        return isset(self::MANUFACTURERS[$manufacturer]);
    }

    /**
     * Prüft ob ein Modell für einen Hersteller existiert
     */
    public function modelExists(string $manufacturer, string $model): bool
    {
        return isset(self::MANUFACTURERS[$manufacturer]['models'][$model]);
    }

    /**
     * Gibt den Epilog Generator Type für ein Modell zurück
     */
    public function getEpilogGenerator(string $manufacturer, string $model): ?string
    {
        if ($manufacturer !== 'epilog' || !isset(self::MANUFACTURERS[$manufacturer]['models'][$model])) {
            return null;
        }

        return self::MANUFACTURERS[$manufacturer]['models'][$model]['epilogPrintApiGenerator'] ?? null;
    }

    /**
     * Prüft ob ein Modell Epilog Print API Support hat
     */
    public function hasEpilogPrintApiSupport(string $manufacturer, string $model): bool
    {
        if ($manufacturer !== 'epilog' || !isset(self::MANUFACTURERS[$manufacturer]['models'][$model])) {
            return false;
        }

        return isset(self::MANUFACTURERS[$manufacturer]['models'][$model]['epilogPrintApiSupport']);
    }
}
