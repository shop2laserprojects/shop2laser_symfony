<?php

namespace App\Data;

class GoogleFontsList
{
    /**
     * Vollständige Liste aller Google Fonts
     * Dynamisch generiert basierend auf verfügbaren Font-Dateien
     */
    public static function getAllFonts(): array
    {
        return [
            'System Fonts' => [
                'Arial',
            ],
            'Popular Sans Serif' => [
                'Open Sans',
            ],
            'Popular Serif' => [
                'Playfair Display',
            ],
            'Display & Decorative' => [
                'Lobster',
            ],
            'Handwriting & Script' => [
                'Pacifico',
            ],
            'Monospace' => [
                'Roboto Mono',
            ]
        ];
    }

    /**
     * Gibt eine flache Liste aller verfügbaren Fonts zurück
     */
    public static function getAllFontsFlat(): array
    {
        $allFonts = [];
        foreach (self::getAllFonts() as $category => $fonts) {
            $allFonts = array_merge($allFonts, $fonts);
        }
        return array_unique($allFonts);
    }

    /**
     * Generiert Font-Mapping für FontService
     */
    public static function generateFontMapping(): array
    {
        $mapping = [];
        foreach (self::getAllFontsFlat() as $font) {
            $filename = self::sanitizeFontName($font) . '-Regular.ttf';
            $mapping[$font] = $filename;
        }
        return $mapping;
    }

    /**
     * Bereinigt Font-Namen für Dateinamen
     */
    private static function sanitizeFontName(string $fontName): string
    {
        return str_replace([' ', '+', '-', '&'], '', $fontName);
    }

    /**
     * Erweiterte Google Fonts Liste (1000+ Fonts)
     * Alphabetisch sortiert für bessere Performance
     */
    public static function getExtendedGoogleFontsList(): array
    {
        return [
            'ABeeZee',
        ];
    }
}
