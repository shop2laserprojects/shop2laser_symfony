<?php

namespace App\Service;

use App\Config\SvgMode;
use App\Entity\Grid;
use DOMDocument;

class SvgGenerationService
{
    private SvgMode $svgMode = SvgMode::DPI_72;

    private ImageService $imageService;

    public function __construct(ImageService $imageService)
    {
        $this->imageService = $imageService;
    }

    /**
     * Erstellt den SVG-Header mit den grundlegenden Metadaten
     *
     * @param Grid $grid Das Grid für die Dimensionen
     * @return string SVG-Header
     */
    public function createSvgHeader(Grid $grid): string
    {
        $svg = '<?xml version="1.0" encoding="UTF-8" standalone="no" ?>' . PHP_EOL;
        $svg .= '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">' . PHP_EOL;

        // SVG-Modus Kommentar hinzufügen
        $modeComment = $this->getSvgModeComment();
        if ($modeComment) {
            $svg .= $modeComment . PHP_EOL;
        }

        $svg .= sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="%smm" height="%smm" viewBox="0 0 %s %s">%s',
            $grid->getWorkSurfaceWidth(),
            $grid->getWorkSurfaceHeight(),
            $grid->getWorkSurfaceWidth(),
            $grid->getWorkSurfaceHeight(),
            PHP_EOL
        );

        return $svg;
    }

    /**
     * Erstellt einen SVG-Kommentar mit dem aktuellen SVG-Modus
     *
     * @return string SVG-Kommentar
     */
    private function getSvgModeComment(): string
    {
        $modeDescription = match ($this->svgMode) {
            SvgMode::DPI_72 => '72 DPI (Standard)',
            SvgMode::DPI_96 => '96 DPI',
            SvgMode::TRANSFORM => 'Transform (Illustrator)',
        };

        return sprintf('<!-- SVG Mode: %s -->', $modeDescription);
    }

    /**
     * Erstellt ein SVG-Rechteck mit exakten Koordinaten
     *
     * @param float $x X-Koordinate
     * @param float $y Y-Koordinate
     * @param float $width Breite
     * @param float $height Höhe
     * @param string $stroke Rahmenfarbe
     * @param string $fill Füllfarbe
     * @param string|null $strokeDasharray Strichmuster (optional)
     * @return string SVG-Rechteck
     */
    public function createRect(
        float $x,
        float $y,
        float $width,
        float $height,
        string $stroke = 'black',
        string $fill = 'none',
        ?string $strokeDasharray = null
    ): string {
        $dashArray = $strokeDasharray ? ' stroke-dasharray="' . $strokeDasharray . '"' : '';

        return sprintf(
            '<rect x="%s" y="%s" width="%s" height="%s" fill="%s" stroke="%s" stroke-width="2" vector-effect="non-scaling-stroke"%s />%s',
            $x,
            $y,
            $width,
            $height,
            $fill,
            $stroke,
            $dashArray,
            PHP_EOL
        );
    }

    /**
     * Erstellt ein SVG-Rechteck mit Stroke-Offset für Vorschauen
     *
     * @param float $x X-Koordinate
     * @param float $y Y-Koordinate
     * @param float $width Breite
     * @param float $height Höhe
     * @param string $stroke Rahmenfarbe
     * @param string $fill Füllfarbe
     * @param string|null $strokeDasharray Strichmuster (optional)
     * @return string SVG-Rechteck
     */
    public function createOutlineRect(
        float $x,
        float $y,
        float $width,
        float $height,
        string $stroke = 'black',
        string $fill = 'none',
        ?string $strokeDasharray = null
    ): string {
        $dashArray = $strokeDasharray ? ' stroke-dasharray="' . $strokeDasharray . '"' : '';

        return sprintf(
            '<rect x="%s" y="%s" width="%s" height="%s" fill="%s" stroke="%s" stroke-width="1"%s />%s',
            $x - 0.5,
            $y - 0.5,
            $width + 1,
            $height + 1,
            $fill,
            $stroke,
            $dashArray,
            PHP_EOL
        );
    }

    /**
     * Erstellt ein SVG-Text-Element
     *
     * @param float $x X-Koordinate
     * @param float $y Y-Koordinate
     * @param string $text Text
     * @param string $fontFamily Schriftart
     * @param float $fontSize Schriftgröße
     * @param string $fill Textfarbe
     * @param string $textAnchor Textausrichtung (start, middle, end)
     * @param string|null $transform Transformationsattribut (optional)
     * @return string SVG-Text-Element
     */
    public function createText(
        float $x,             // x-Position des Text-Anfangs
        float $y,             // y-Position (Baseline) des Texts
        string $text,          // der anzuzeigende Text
        string $fontFamily,    // Schriftfamilie, z.B. "Go Noto Kurrent-Regular"
        float $fontSize,      // Schriftgröße in user-Einheiten (z.B. mm oder px)
        string $fill = 'black',       // Textfarbe (Standard: schwarz)
        string $textAnchor = 'start', // Textausrichtung: "start" | "middle" | "end"
        ?string $transform = null     // optionales Transformations-Attribut, z.B. "rotate(45 10,20)"
    ): string
    {
        /**
         * warum wurde text-before-edge eingeführt?
         * Im Browser: Falsche Positionierung, viel zu tief
         * In Lightburn: Augenscheinlich gleiches ergebnis wie ohne dominant-baseline, da vmtl. nicht interpretiert wird
         */
        #$attributes = 'text-anchor="' . $textAnchor . '" dominant-baseline="text-before-edge"';
        $attributes = 'text-anchor="' . $textAnchor . '"';


        if ($transform) {
            $attributes .= ' transform="' . $transform . '"';
        }


        return sprintf(
            '<text x="%s" y="%s" fill="%s" font-family="%s" font-size="%s" %s>%s</text>%s',
            $x,
            $y,
            $fill,
            $fontFamily,
            $fontSize,
            $attributes,
            htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
            PHP_EOL
        );
    }

    public function setSvgMode(SvgMode $mode): void
    {
        $this->svgMode = $mode;
    }

    public function getSvgMode(): SvgMode
    {
        return $this->svgMode;
    }

    public function createImage(
        ?string $color,
        float $x,
        float $y,
        float $width,
        float $height,
        string $svgContent,
        ?string $transform = null
    ): string {
        // Farbüberschreibung VOR der Sanitization anwenden!
        $processedSvgContent = $svgContent;
        
        // Für TextWithImage-Elemente immer anwenden, auch wenn $color null ist
        if ($color || strpos($svgContent, '<style>') !== false || strpos($svgContent, '<defs>') !== false) {
            // Verwende die übergebene Farbe oder schwarz als Fallback
            $colorToUse = $color ?: '#000000';
            $processedSvgContent = $this->applySvgColorOverride($svgContent, $colorToUse);
        }
        
        // NACH der Farbüberschreibung sanitizen
        $cleanedSvgContent = $this->imageService->getSanitizedSvg($processedSvgContent);

        // Prüfen ob Transform-Modus verwendet wird (erkennbar an scale/originalWidth im SVG)
        if ($this->svgMode === SvgMode::TRANSFORM && strpos($svgContent, 'data-scale') !== false) {
            // Transform Modus - verwende <g> Element mit Transform
            $transformAttr = $transform ? " $transform" : '';
            return sprintf(
                '<g transform="translate(%f,%f)%s">%s</g>',
                $x,
                $y,
                $transformAttr,
                $cleanedSvgContent
            );
        }

        // DPI-basierte Modi - das SVG ist bereits korrekt skaliert
        $doc = new DOMDocument();
        $doc->loadXML($cleanedSvgContent);
        $svgElement = $doc->getElementsByTagName('svg')->item(0);

        if (!$svgElement) {
            return '';
        }

        // Position und Größe setzen
        $svgElement->setAttribute('x', $x);
        $svgElement->setAttribute('y', $y);
        $svgElement->setAttribute('width', $width . 'mm');
        $svgElement->setAttribute('height', $height . 'mm');

        // Transform-Attribut hinzufügen, falls vorhanden
        if ($transform) {
            $svgElement->setAttribute('transform', $transform);
        }

        return $doc->saveXML($doc->documentElement);
    }

    /**
     * Wendet eine Farbüberschreibung auf ein SVG an
     *
     * @param string $svgContent SVG-Inhalt
     * @param string $color Neue Farbe (Hex-Format)
     * @return string SVG mit überschriebenen Farben
     */
    private function applySvgColorOverride(string $svgContent, string $color): string
    {
        // Einfache String-Ersetzung für CSS-Styles
        $modifiedContent = $svgContent;
        
        // Ersetze stroke-Werte in CSS (außer "none")
        $modifiedContent = preg_replace('/stroke\s*:\s*#[0-9a-fA-F]{3,6}/i', 'stroke:' . $color, $modifiedContent);
        
        // Ersetze fill-Werte in CSS (außer "none")
        $modifiedContent = preg_replace('/fill\s*:\s*#[0-9a-fA-F]{3,6}/i', 'fill:' . $color, $modifiedContent);

        // Ersetze stroke-Attribute in SVG-Elementen, aber NICHT wenn der Wert "none" ist
        $modifiedContent = preg_replace('/stroke="(?!none")[^"]*"/i', 'stroke="' . $color . '"', $modifiedContent);

        // Ersetze fill-Attribute in SVG-Elementen, aber NICHT wenn der Wert "none" ist
        $modifiedContent = preg_replace('/fill="(?!none")[^"]*"/i', 'fill="' . $color . '"', $modifiedContent);
        
        // Nur für SVGs ohne jegliche Farbattribute: Setze globales fill-Attribut am SVG-Root
        if (strpos($modifiedContent, 'fill=') === false && strpos($modifiedContent, 'stroke=') === false) {
            $modifiedContent = preg_replace('/<svg([^>]*?)>/i', '<svg$1 fill="' . $color . '">', $modifiedContent);
        }
        
        return $modifiedContent;
    }

    /**
     * Erstellt ein SVG-Path-Element für Text-Pfade
     *
     * @param float $x X-Koordinate
     * @param float $y Y-Koordinate
     * @param string $pathData SVG-Pfad-Daten
     * @param string $fill Füllfarbe
     * @param string|null $transform Transformationsattribut (optional)
     * @return string SVG-Path-Element
     */
    public function createPath(
        float $x,
        float $y,
        string $pathData,
        string $fill = 'black',
        ?string $transform = null
    ): string {
        $attributes = sprintf('fill="%s"', $fill);

        // Transform-Attribut für Position und optionale Rotation
        $transformAttr = sprintf('translate(%s,%s)', $x, $y);
        if ($transform) {
            $transformAttr .= ' ' . $transform;
        }
        $attributes .= sprintf(' transform="%s"', $transformAttr);

        return sprintf(
            '<path d="%s" %s />%s',
            $pathData,
            $attributes,
            PHP_EOL
        );
    }

    /**
     * Erstellt ein SVG-Kreis-Element
     *
     * @param float $cx X-Koordinate des Mittelpunkts
     * @param float $cy Y-Koordinate des Mittelpunkts
     * @param float $r Radius
     * @param string $fill Füllfarbe
     * @return string SVG-Kreis-Element
     */
    public function createCircle(float $cx, float $cy, float $r, string $fill = 'black'): string
    {
        return sprintf(
            '<circle cx="%s" cy="%s" r="%s" fill="%s" />%s',
            $cx,
            $cy,
            $r,
            $fill,
            PHP_EOL
        );
    }

    /**
     * Schließt das SVG-Element
     *
     * @return string SVG-Abschluss
     */
    public function closeSvg(): string
    {
        return '</svg>';
    }
}
