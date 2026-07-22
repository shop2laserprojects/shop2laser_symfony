<?php

namespace App\Service\Epilog\ConfigBuilder;

use App\Entity\Color;
use App\Entity\Laser;
use App\Entity\Task;
use App\Entity\User;
use App\Repository\ColorRepository;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

abstract class AbstractEpilogConfigBuilder
{
    protected ColorRepository $colorRepository;
    protected LoggerInterface $logger;
    protected TranslatorInterface $translator;

    public function __construct(
        ColorRepository $colorRepository,
        LoggerInterface $logger,
        TranslatorInterface $translator
    ) {
        $this->colorRepository = $colorRepository;
        $this->logger = $logger;
        $this->translator = $translator;
    }

    /**
     * Erstellt die vollständige JSON-Konfiguration für einen Task
     */
    abstract public function buildConfig(
        Task $task,
        Laser $laser,
        User $user,
        string $svgContent,
        int $side = 1
    ): array;

    /**
     * Erstellt die vollständige JSON-Konfiguration für ein Jig
     */
    abstract public function buildConfigForJig(
        $grid,
        Laser $laser,
        User $user,
        string $svgContent,
        string $jigColor,
        string $numberingColor
    ): array;

    /**
     * Extrahiert verwendete Farben aus SVG
     */
    protected function extractColorsFromSvg(string $svgContent): array
    {
        $colors = [];

        // Suche nach stroke="..." und fill="..." Attributen
        preg_match_all('/(stroke|fill)="([^"]+)"/', $svgContent, $matches);

        foreach ($matches[2] as $color) {
            // Ignoriere 'none' und 'transparent'
            if ($color === 'none' || $color === 'transparent') {
                continue;
            }

            // Konvertiere zu Hex wenn nötig
            $hexColor = $this->normalizeColor($color);
            if ($hexColor && !in_array($hexColor, $colors)) {
                $colors[] = $hexColor;
            }
        }

        // Wenn keine Farben gefunden, Standard schwarz verwenden
        if (empty($colors)) {
            $colors[] = '#000000';
        }

        return $colors;
    }

    /**
     * Normalisiert eine Farbe zu Hex-Format
     */
    protected function normalizeColor(string $color): ?string
    {
        // Bereits Hex?
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return strtolower($color);
        }

        // Kurzes Hex (#RGB)?
        if (preg_match('/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/', $color, $matches)) {
            return '#' . $matches[1] . $matches[1] . $matches[2] . $matches[2] . $matches[3] . $matches[3];
        }

        // RGB-Format?
        if (preg_match('/^rgb\((\d+),\s*(\d+),\s*(\d+)\)$/', $color, $matches)) {
            $r = sprintf('%02x', min(255, (int)$matches[1]));
            $g = sprintf('%02x', min(255, (int)$matches[2]));
            $b = sprintf('%02x', min(255, (int)$matches[3]));
            return '#' . $r . $g . $b;
        }

        // Named colors
        $namedColors = [
            'black' => '#000000',
            'white' => '#ffffff',
            'red' => '#ff0000',
            'green' => '#008000',
            'blue' => '#0000ff',
            'yellow' => '#ffff00',
            'cyan' => '#00ffff',
            'magenta' => '#ff00ff',
            'gray' => '#808080',
            'grey' => '#808080',
        ];

        $lowerColor = strtolower($color);
        if (isset($namedColors[$lowerColor])) {
            return $namedColors[$lowerColor];
        }

        return null;
    }

    /**
     * Hole Color-Entities des Users und erstelle Color-Map
     */
    protected function getUserColorMap(User $user): array
    {
        $userColors = $this->colorRepository->findBy(['user' => $user]);
        $colorMap = [];
        foreach ($userColors as $color) {
            $colorMap[strtolower($color->getHexValue())] = $color;
        }
        return $colorMap;
    }

    /**
     * Erstelle Processes aus verwendeten Farben
     */
    protected function createProcessesFromColors(array $usedColors, array $colorMap, User $user): array
    {
        $processes = [];
        foreach ($usedColors as $hexColor) {
            $colorEntity = $colorMap[strtolower($hexColor)] ?? null;

            if (!$colorEntity) {
                $this->logger->warning($this->translator->trans('epilog.error.color_not_found', [], 'epilog'), [
                    'color' => $hexColor,
                    'user' => $user->getUuid()
                ]);
                continue;
            }

            $process = $this->createProcessFromColor($colorEntity, $hexColor);
            if ($process) {
                $processes[] = $process;
            }
        }

        return $processes;
    }

    /**
     * Erstellt ein Process-Objekt aus einer Color-Entity
     * Muss von Subklassen überschrieben werden
     */
    abstract protected function createProcessFromColor(Color $color, string $hexColor): ?array;

    /**
     * Konvertiert Hz zu Prozent (für Processes/G2/Fusion)
     */
    protected function convertHzToPercent(?int $frequencyHz): float
    {
        if ($frequencyHz === null) {
            return 100.0;
        }
        // Max 5000 Hz = 100%
        return max(1.0, min(100.0, ($frequencyHz / 5000.0) * 100.0));
    }

    /**
     * Erstellt einen Standard-Prozess falls keine Farben gefunden
     */
    abstract protected function createDefaultProcess(): array;
}
