<?php

namespace App\Service;

use App\Data\GoogleFontsList;
use App\Entity\Font;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;


class FontService
{
    private const FONT_MAP = [
        // System Fonts
        'Go Noto Kurrent-Regular' => 'Go Noto Kurrent-Regular.ttf',
    ];

    private array $extendedFontMap;

    private LoggerInterface $logger;
    private FontsService $fontsService;
    private EntityManagerInterface $entityManager;
    private UrlGeneratorInterface $urlGenerator;

    /**
     * Basispfad zu den Schriftarten
     */
    private const FONTS_BASE_PATH = __DIR__ . '/../../assets/fonts/';

    /**
     * Mapping von Schriftnamen zu Dateinamen
     */


    private const FONT_CORRECTION_FACTOR_MAP = [
        // System Fonts
        'Go Noto Kurrent-Regular' => 1,
    ];

    public function __construct(
        LoggerInterface $fontLogger,
        FontsService $fontsService,
        EntityManagerInterface $entityManager,
        UrlGeneratorInterface $urlGenerator
    ) {
        $this->logger = $fontLogger;
        $this->fontsService = $fontsService;
        $this->entityManager = $entityManager;
        $this->urlGenerator = $urlGenerator;
        $this->extendedFontMap = self::FONT_MAP;
    }

    public function getFontPath(string $fontName, User $user): string
    {
        $customFont = $this->fontsService->loadFont($fontName, $user);

        if ($customFont !== null) {
            return $customFont['path'];
        }
        if (isset(self::FONT_MAP[$fontName])) {
            return self::FONTS_BASE_PATH . self::FONT_MAP[$fontName];
        }

        throw new \Exception('Font missing' . $customFont['path']);
    }

    /**
     * Ermittelt den vollständigen Pfad zu einer Schriftdatei
     *
     * @param string $fontName Name der Schriftart
     * @return string Vollständiger Pfad zur Schriftdatei
     */


    /**
     * Berechnet die optimale Schriftgröße und Y-Offset, damit der Text in den verfügbaren Bereich passt.
     * Nutzt die tatsächlich gemessene Bounding Box für Breite und Höhe.
     */
    public function calculateFittingFontSize(
        string $text,
        string $fontName,
        float $initialFontSize,
        float $availableWidth,
        ?float $availableHeight = null,
        float $minFontSize = 1,
        ?User $user = null
    ): array {
        $fontPath = $this->getFontPath($fontName, $user);
        $fontSize = $initialFontSize;

        // 1. Echte Bounding Box für den konkreten Text ermitteln
        $bbox = imagettfbbox($fontSize, 0, $fontPath, $text);
        $widthPx = abs($bbox[4] - $bbox[0]);
        $heightPx = max($bbox[1], $bbox[3], $bbox[5], $bbox[7]) - min($bbox[1], $bbox[3], $bbox[5], $bbox[7]);

        // 2. Skalierungsfaktor für Breite/Höhe berechnen
        $scaleW = $availableWidth / $widthPx;
        $scaleH = $availableHeight !== null
            ? $availableHeight / $heightPx
            : $scaleW;

        #$marginFactor = 0.92; // etwas Luft
        $marginFactor = 1; // etwas Luft
        $scale = min($scaleW, $scaleH, 1) * $marginFactor;
        $fontSize = max($initialFontSize * $scale, $minFontSize);
        // abrunden auf 1 nachkommastelle
        $fontSize = round($fontSize,1);

        // 3. Nach neuer Größe: Bounding Box neu holen und yOffset bestimmen
        $tBox = $this->getTypographicBox($fontPath, $fontSize, $text);

        return [
            'fontSize' => $fontSize,
            'yOffset'  => $tBox['yOffset'],
        ];
    }
    /**
     * Berechnet die tatsächliche Bounding Box für einen typischen Text inkl. Akzenten, Ober- und Unterlängen.
     * Gibt Höhe, Y-Offset, minY und maxY zurück.
     */
    function getTypographicBox($fontPath, $fontSize, $text) {
        // Standard-Referenztext deckt alle Ober- & Unterlängen ab, falls kein Text übergeben wird.
        $bbox = imagettfbbox($fontSize, 0, $fontPath, $text);

        // Alle Y-Koordinaten extrahieren
        $ys = [$bbox[1], $bbox[3], $bbox[5], $bbox[7]];
        $minY = min($ys);
        $maxY = max($ys);

        $height = $maxY - $minY;
        // Der Y-Offset zur optischen Zentrierung (Grundlinie nach unten korrigieren)
        $yOffset = -$minY - ($height / 2);

        return [
            'minY' => $minY,
            'maxY' => $maxY,
            'height' => $height,
            'yOffset' => $yOffset,
        ];
    }

    /**
     * Berechnet die Textbreite für einen gegebenen Text und Schriftgröße
     *
     * @param string $text Der zu messende Text
     * @param string $fontName Name der Schriftart
     * @param float $fontSize Schriftgröße (in px)
     * @return float Textbreite in mm
     */
    public function calculateTextWidth(string $text, string $fontName, float $fontSize, User $user): float
    {
        $fontPath = $this->getFontPath($fontName, $user);
        $correctionFactor = $this->getFontCorrectionFactor($fontName);
        $bbox = imagettfbbox($fontSize * 0.75, 0, $fontPath, $text);
        $width = abs($bbox[4] - $bbox[0]);
        return $width * $correctionFactor;
    }

    private function getFontCorrectionFactor(string $fontName)
    {
        return self::FONT_CORRECTION_FACTOR_MAP[$fontName] ?? 1;
    }

    /**
     * Gibt alle verfügbaren Schriftarten zurück
     *
     * @return array Array mit allen verfügbaren Schriftarten
     */
    

    /**
     * Gibt alle verfügbaren Schriftarten gruppiert nach Kategorie zurück
     *
     * @return array Array mit Schriftarten gruppiert nach Kategorien
     */
    public function getAvailableFontsByCategory(): array
    {
        return GoogleFontsList::getAllFonts();
    }

    /**
     * Gibt alle verfügbaren Google Fonts zurück (1000+ Fonts)
     *
     * @return array Array mit allen Google Fonts
     */
    public function getAllGoogleFonts(): array
    {
        return GoogleFontsList::getExtendedGoogleFontsList();
    }

    /**
     * Kombiniert kategorisierte und erweiterte Fonts
     *
     * @return array Array mit allen verfügbaren Fonts
     */
    public function getAllAvailableFonts(User $user): array
    {
        $result = [];

        // Standard-Fonts aus der FONT_MAP
        foreach (self::FONT_MAP as $fontName => $fontPath) {
            $result[$fontName] = [
                'name' => $fontName,
                'path' => self::FONTS_BASE_PATH . $fontPath,
                'debug' => 'Universal Font'
            ];
        }

        // Benutzerdefinierte Schriften aus der Datenbank
        if ($user !== null) {
            $customFonts = $this->entityManager->getRepository(Font::class)
                ->findBy(['user' => $user]);

            foreach ($customFonts as $font) {
                $fontData = $this->fontsService->loadFont($font->getName(), $user);
                if ($fontData !== null) {
                    $result[$font->getName()] = [
                        'name' => $font->getName(),
                        'path' => $fontData['path'],
                        'debug' => 'Custom Font'
                    ];
                }
            }
        }

        return $result;
    }
}
