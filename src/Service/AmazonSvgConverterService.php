<?php

namespace App\Service;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use App\Service\FontService;

/**
 * Service zur Konvertierung und Verarbeitung von Amazon SVGs
 *
 * Konvertiert Amazon SVGs mit externen Fonts zu Pfad-basierten SVGs
 * und skaliert diese auf Produkt-Dimensionen mit Clipping
 */
class AmazonSvgConverterService
{
    private LoggerInterface $logger;
    private ColorService $colorService;
    private FontService $fontService;
    private string $textToSvgServerUrl;

    public function __construct(
        LoggerInterface $logger,
        ColorService $colorService,
        FontService $fontService
    ) {
        $this->logger = $logger;
        $this->colorService = $colorService;
        $this->fontService = $fontService;
        $this->textToSvgServerUrl = $_ENV['TEXT_TO_SVG_SERVER_URL'] ?? 'http://localhost:3000';
    }

    /**
     * Extrahiert SVG-Dateiname aus Amazon JSON
     *
     * Sucht in customizationData nach dem SVG-Feld
     *
     * @param array $amazonJson Das Amazon Customization JSON
     * @return string|null SVG-Dateiname falls gefunden, sonst null
     */
    public function extractSvgFilenameFromAmazonJson(array $amazonJson): ?string
    {
        // Direkter Pfad: customizationData.children[].children[].svg
        $customizationData = $amazonJson['customizationData'] ?? [];

        if (!empty($customizationData)) {
            $svgFilename = $this->findSvgInCustomizationData($customizationData);
            if ($svgFilename) {
                return $svgFilename;
            }
        }

        // Fallback: customizationInfo.version3.0.surfaces[].areas[].svgImage
        $customizationInfo = $amazonJson['customizationInfo'] ?? [];
        $surfaces = $customizationInfo['version3.0']['surfaces'] ?? [];
        foreach ($surfaces as $surface) {
            foreach ($surface['areas'] ?? [] as $area) {
                if (!empty($area['svgImage'])) {
                    return $area['svgImage'];
                }
            }
        }

        return null;
    }

    /**
     * Sucht rekursiv nach dem SVG-Dateiname in der customizationData Struktur
     */
    private function findSvgInCustomizationData(array $data): ?string
    {
        // Direkt auf svg-Key prüfen (PreviewContainerCustomization hat dieses Feld)
        if (isset($data['svg']) && !empty($data['svg'])) {
            return $data['svg'];
        }

        // Rekursiv durch children
        if (isset($data['children']) && is_array($data['children'])) {
            foreach ($data['children'] as $child) {
                $result = $this->findSvgInCustomizationData($child);
                if ($result !== null) {
                    return $result;
                }
            }
        }

        return null;
    }

    /**
     * Konvertiert Amazon SVG zu einem produktspezifischen SVG mit Clipping
     *
     * @param string $amazonSvgContent Das originale Amazon SVG
     * @param float $productWidth Produkt-Breite in mm
     * @param float $productHeight Produkt-Höhe in mm
     * @param User $user User für Farbmapping
     * @param string|null $targetColorCode Ziel-Farbcode (falls null: erste verfügbare Farbe)
     * @return array Result mit 'svgContent', 'success', 'error'
     */
    public function convertAmazonSvgToProduct(
        string $amazonSvgContent,
        float $productWidth,
        float $productHeight,
        User $user,
        ?string $targetColorCode = null,
        float $paddingPercent = 0
    ): array {
        try {
            $this->logger->info('Starting Amazon SVG conversion', [
                'product_dimensions' => "{$productWidth}mm x {$productHeight}mm",
                'user' => $user->getEmailAddress(),
                'svg_length' => strlen($amazonSvgContent)
            ]);

            // SCHRITT 1: Amazon SVG Text zu Pfaden konvertieren
            $convertedResult = $this->convertAmazonSvgTextToPaths($amazonSvgContent, $user);

            if (!$convertedResult['success']) {
                return [
                    'success' => false,
                    'error' => 'Text-to-path conversion failed: ' . ($convertedResult['error'] ?? 'Unknown error'),
                    'svgContent' => null
                ];
            }

            $pathBasedSvg = $convertedResult['svgContent'];
            $this->logger->info('Amazon SVG text-to-paths conversion completed', [
                'converted_texts' => $convertedResult['textCount'] ?? 0
            ]);

            // SCHRITT 2: Farben anpassen (weiß/schwarz → User-Gravurfarbe)
            $colorMappedSvg = $this->mapAmazonColors($pathBasedSvg, $user, $targetColorCode);

            // SCHRITT 2.5: mask-fit anwenden (Skalierung mit Padding) VOR dem Clipping
            if ($paddingPercent != 0) {
                $this->logger->info('Applying mask-fit before product clipping', [
                    'padding_percent' => $paddingPercent
                ]);
                $colorMappedSvg = $this->applyMaskFit($colorMappedSvg, $paddingPercent);
            }

            // SCHRITT 3: Clipping anwenden (Ausschnitt auf Element-Dimensionen)
            $clippedSvg = $this->applyProductClipping(
                $colorMappedSvg,
                $productWidth,
                $productHeight
            );

            $this->logger->info('Amazon SVG conversion completed successfully', [
                'final_svg_length' => strlen($clippedSvg)
            ]);

            return [
                'success' => true,
                'svgContent' => $clippedSvg,
                'convertedTexts' => $convertedResult['textCount'] ?? 0,
                'error' => null
            ];
        } catch (\Exception $e) {
            $this->logger->error('Amazon SVG conversion failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'svgContent' => null
            ];
        }
    }

    /**
     * Konvertiert Text-Elemente im Amazon SVG zu Pfaden via text-to-svg-server (opentype.js)
     *
     * Wird auch direkt vom FileTransferOrderImporter genutzt, um das SVG
     * bereits beim Import in Pfade umzuwandeln.
     */
    public function convertAmazonSvgTextToPaths(string $svgContent, ?User $user = null): array
    {
        try {
            // User-Fonts als Fallback für fehlende @font-face URLs mitschicken
            $localFonts = [];
            if ($user !== null) {
                try {
                    $localFonts = $this->fontService->getAllAvailableFonts($user);
                } catch (\Exception $e) {
                    $this->logger->warning('Could not load user fonts for text-to-path conversion', [
                        'error' => $e->getMessage()
                    ]);
                }
            }

            $requestData = [
                'svgContent' => $svgContent,
                'localFonts' => $localFonts,
            ];

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\n",
                    'content' => json_encode($requestData),
                    'timeout' => 30,
                    'ignore_errors' => true
                ]
            ]);

            $response = @file_get_contents($this->textToSvgServerUrl . '/convert-amazon-svg', false, $context);

            if ($response === false) {
                $this->logger->warning('text-to-svg server not reachable, using original SVG content');
                // Wenn Server nicht erreichbar, originales SVG weiterverarbeiten
                return [
                    'success' => true,
                    'svgContent' => $svgContent,
                    'textCount' => 0,
                    'converted' => false
                ];
            }

            // HTTP Status prüfen
            $httpResponseHeader = $http_response_header ?? [];
            $statusCode = 200;
            foreach ($httpResponseHeader as $header) {
                if (preg_match('/HTTP\/\d\.\d\s+(\d+)/', $header, $matches)) {
                    $statusCode = (int)$matches[1];
                    break;
                }
            }

            $result = json_decode($response, true);

            if ($statusCode >= 400 || !$result) {
                $this->logger->warning('text-to-svg server returned error, using original SVG', [
                    'status' => $statusCode,
                    'error' => $result['error'] ?? 'Unknown error'
                ]);
                return [
                    'success' => true,
                    'svgContent' => $svgContent,
                    'textCount' => 0,
                    'converted' => false
                ];
            }

            // Server-Response: { svgContent, converted, textCount, totalTextElements }
            // Kein 'success' Key vom Server - prüfen ob svgContent vorhanden
            if (!isset($result['svgContent'])) {
                return [
                    'success' => true,
                    'svgContent' => $svgContent,
                    'textCount' => 0,
                    'converted' => false
                ];
            }

            return [
                'success' => true,
                'svgContent' => $result['svgContent'],
                'textCount' => $result['textCount'] ?? 0,
                'converted' => $result['converted'] ?? false
            ];
        } catch (\Exception $e) {
            $this->logger->error('Amazon SVG text-to-paths conversion failed', [
                'error' => $e->getMessage()
            ]);

            // Graceful fallback: originales SVG verwenden
            return [
                'success' => true,
                'svgContent' => $svgContent,
                'textCount' => 0,
                'converted' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Mappt Amazon-Farben auf User-Gravurfarbe
     *
     * Amazon verwendet weiß (#ffffff) für Gravur-Text.
     * Wir ersetzen das durch die konfigurierte Gravurfarbe des Users.
     */
    private function mapAmazonColors(string $svgContent, User $user, ?string $targetColorCode): string
    {
        // Zielfarbe ermitteln
        $targetColor = null;

        if ($targetColorCode) {
            $colorMap = $this->colorService->getColorMap($user);
            $targetColor = $colorMap[$targetColorCode] ?? null;
        }

        if (!$targetColor) {
            // Erste verfügbare Farbe des Users nehmen
            $colorMap = $this->colorService->getColorMap($user);
            if (!empty($colorMap)) {
                $targetColor = reset($colorMap);
            }
        }

        if (!$targetColor) {
            // Fallback: schwarz
            $targetColor = '#000000';
        }

        $hexColor = $targetColor instanceof \App\Entity\Color
            ? $targetColor->getHexValue()
            : (string)$targetColor;

        // Normalisierung
        if (!str_starts_with($hexColor, '#')) {
            $hexColor = '#' . $hexColor;
        }

        $this->logger->info('Mapping Amazon colors', [
            'target_color' => $hexColor,
            'color_code' => $targetColorCode
        ]);

        // Ersetze weiß UND schwarz in allen Varianten durch Zielfarbe
        // Fabric.js erzeugt fill="rgb(255,255,255)" als Attribut-Format
        // Nach text-to-path Konvertierung wird weiß oft zu schwarz (#000000)
        $svgContent = str_replace(
            [
                // Weiß-Varianten
                'fill="rgb(255,255,255)"',
                'fill="rgb(255, 255, 255)"',
                'fill: rgb(255,255,255)',
                'fill:rgb(255,255,255)',
                'fill: rgb(255, 255, 255)',
                'fill:rgb(255, 255, 255)',
                'fill="#ffffff"',
                'fill="#FFFFFF"',
                'fill="#fff"',
                'fill="#FFF"',
                'fill="white"',
                // Schwarz-Varianten (text-to-path default)
                'fill="#000000"',
                'fill="#000"',
                'fill="rgb(0,0,0)"',
                'fill="rgb(0, 0, 0)"',
                'fill="black"',
            ],
            [
                // Weiß-Ersetzungen
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                'fill: ' . $hexColor,
                'fill:' . $hexColor,
                'fill: ' . $hexColor,
                'fill:' . $hexColor,
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                // Schwarz-Ersetzungen
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
                'fill="' . $hexColor . '"',
            ],
            $svgContent
        );

        // Auch im style-Attribut: fill: rgb(255,255,255) oder rgb(0,0,0)
        $svgContent = preg_replace(
            '/fill:\s*rgb\(255\s*,\s*255\s*,\s*255\s*\)/i',
            'fill: ' . $hexColor,
            $svgContent
        );
        $svgContent = preg_replace(
            '/fill:\s*rgb\(0\s*,\s*0\s*,\s*0\s*\)/i',
            'fill: ' . $hexColor,
            $svgContent
        );

        // Hex-Weiß im style-Attribut
        $svgContent = preg_replace(
            '/fill:\s*#(?:fff(?:fff)?|FFFFFF|ffffff)\b/i',
            'fill: ' . $hexColor,
            $svgContent
        );
        // Hex-Schwarz im style-Attribut
        $svgContent = preg_replace(
            '/fill:\s*#(?:000(?:000)?)\b/i',
            'fill: ' . $hexColor,
            $svgContent
        );

        // Pfad-Elemente ohne fill-Attribut: Zielfarbe hinzufügen
        // Der text-to-svg-Server erzeugt oft <path>-Elemente ohne fill,
        // die dann den SVG-Default (schwarz) verwenden
        $svgContent = preg_replace(
            '/<path(?![^>]*\bfill\b)([^>]*?)(\s*\/?>)/i',
            '<path fill="' . $hexColor . '"$1$2',
            $svgContent
        );

        // Dasselbe für <g>-Elemente ohne fill (die Kinder erben dann die Farbe)
        $svgContent = preg_replace(
            '/<g(?![^>]*\bfill\b)([^>]*?)>/i',
            '<g fill="' . $hexColor . '"$1>',
            $svgContent
        );

        return $svgContent;
    }

    /**
     * Wendet Produkt-Clipping auf das Amazon SVG an
     *
     * Das Amazon SVG hat ViewBox 0 0 400 400 (quadratisch).
     * Wir legen das Produkt-Rechteck horizontal zentriert darüber
     * und schneiden den weißen Rand links/rechts weg.
     *
     * Beispiel: Produkt 100mm x 260mm
     * - Volle Höhe: 400px
     * - Clip-Breite: 400 * (100/260) ≈ 154px
     * - Start-X: (400 - 154) / 2 = 123px
     * - ViewBox: "123 0 154 400"
     * - Ergebnis: <svg width="100mm" height="260mm" viewBox="123 0 154 400">
     */
    private function applyProductClipping(
        string $svgContent,
        float $productWidth,
        float $productHeight
    ): string {
        // Originale SVG ViewBox ermitteln
        $originalViewBox = $this->extractViewBox($svgContent);
        $svgWidth = $originalViewBox['width'];   // meist 400
        $svgHeight = $originalViewBox['height']; // meist 400

        // Clip-Breite berechnen (Seitenverhältnis behalten, volle Höhe)
        $aspectRatio = $productWidth / $productHeight;
        $clipWidth = $svgHeight * $aspectRatio;
        $clipHeight = $svgHeight; // volle Höhe

        // Horizontal zentrieren
        $startX = ($svgWidth - $clipWidth) / 2;
        $startY = 0;

        $this->logger->info('Applying product clipping to Amazon SVG', [
            'original_viewbox' => "{$svgWidth}x{$svgHeight}",
            'product_dimensions' => "{$productWidth}mm x {$productHeight}mm",
            'clip_area' => "x={$startX}, y={$startY}, w={$clipWidth}, h={$clipHeight}",
            'aspect_ratio' => $aspectRatio
        ]);

        // Inneren SVG-Inhalt extrahieren (alles zwischen <svg...> und </svg>)
        if (!preg_match('/<svg[^>]*>(.*?)<\/svg>/s', $svgContent, $matches)) {
            $this->logger->warning('Could not parse SVG structure, returning as-is');
            return $svgContent;
        }

        $innerContent = $matches[1];

        // clipPaths NICHT entfernen! Amazon SVG verwendet sie um weiße Hintergrund-
        // Rechtecke zu verbergen. Ohne clipPaths würden diese Rechtecke sichtbar werden
        // und den Text überlagern. Das viewBox-Clipping des nested <svg> übernimmt nur
        // das Zuschneiden auf die Element-Dimensionen – die internen clipPaths bleiben nötig.

        // Neues SVG mit korrekter ViewBox und mm-Dimensionen erstellen
        $newViewBox = sprintf(
            '%.4f %.4f %.4f %.4f',
            $startX,
            $startY,
            $clipWidth,
            $clipHeight
        );

        $newSvg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" ' .
            'width="%.2fmm" height="%.2fmm" viewBox="%s" xml:space="preserve">%s</svg>',
            $productWidth,
            $productHeight,
            $newViewBox,
            $innerContent
        );

        // Normalize clipPath positions for CorelDraw compatibility (SVG 1.1 compliance)
        return $this->normalizeClipPathsForCorelDraw($newSvg);
    }

    /**
     * Entfernt alle <clipPath>-Definitionen und clip-path-Attribute aus dem Amazon SVG.
     *
     * Fabric.js erzeugt clipPaths als Textbox-Overflow-Schutz für den Web-Editor.
     * Nach der Text-zu-Pfad-Konvertierung werden diese clipPaths nicht mehr benötigt –
     * die Pfade liegen bereits korrekt im sichtbaren Bereich, und die viewBox des
     * nested <svg> begrenzt den Anzeigebereich.
     *
     * CorelDRAW unterstützt clipPath nicht vollständig (SVG Tiny Einschränkung):
     * - Ohne Fix: weiße Hintergrund-Rechtecke verdecken den Text
     * - Nach Move-to-defs: CorelDraw schneidet Text an den zu kleinen Clip-Rechtecken ab
     * - Diese Lösung: clipPaths komplett entfernen → sauberes SVG ohne Clipping-Artefakte
     */
    private function normalizeClipPathsForCorelDraw(string $svgContent): string
    {
        $doc = new \DOMDocument();
        $doc->preserveWhiteSpace = false;
        $previousUseInternalErrors = libxml_use_internal_errors(true);
        $loaded = $doc->loadXML($svgContent);
        libxml_clear_errors();
        libxml_use_internal_errors($previousUseInternalErrors);

        if (!$loaded) {
            $this->logger->warning('normalizeClipPathsForCorelDraw: could not parse SVG, returning as-is');
            return $svgContent;
        }

        $svgRoot = $doc->documentElement;
        $xpath = new \DOMXPath($doc);

        // SCHRITT 1: Versteckte Elemente entfernen
        $this->removeHiddenElements($doc, $svgRoot);

        // SCHRITT 2: Alle clipPath-Definitionen entfernen
        // Fabric.js clipPaths sind nur für den Web-Editor nötig (Textbox-Overflow-Schutz).
        // Nach text-to-path Konvertierung sind alle Pfade korrekt positioniert.
        // Die viewBox des nested <svg> übernimmt das Clipping auf Produkt-Dimensionen.
        $clipPathDefs = $xpath->query('//*[local-name()="defs"]//*[local-name()="clipPath"]');
        if ($clipPathDefs !== false) {
            $toRemove = [];
            foreach ($clipPathDefs as $cp) {
                $toRemove[] = $cp;
            }
            foreach ($toRemove as $cp) {
                $cp->parentNode->removeChild($cp);
            }
            if (count($toRemove) > 0) {
                $this->logger->debug('Removed clipPath definitions for CorelDraw compatibility', [
                    'count' => count($toRemove)
                ]);
            }
        }

        // Auch clipPaths außerhalb von <defs> entfernen (Fabric.js nested structure)
        $clipPathsOutside = $xpath->query('//*[local-name()="clipPath" and not(ancestor::*[local-name()="defs"])]');
        if ($clipPathsOutside !== false) {
            $toRemove = [];
            foreach ($clipPathsOutside as $cp) {
                $toRemove[] = $cp;
            }
            foreach ($toRemove as $cp) {
                $cp->parentNode->removeChild($cp);
            }
        }

        // SCHRITT 3: Alle clip-path Attribute von Elementen entfernen
        $elementsWithClip = $xpath->query('//*[@clip-path]');
        if ($elementsWithClip !== false) {
            foreach ($elementsWithClip as $el) {
                $el->removeAttribute('clip-path');
            }
        }

        return $doc->saveXML($svgRoot);
    }

    /**
     * Entfernt Elemente mit visibility:hidden und/oder fill-opacity:0 rekursiv
     */
    private function removeHiddenElements(\DOMDocument $doc, \DOMElement $element): void
    {
        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $children[] = $child;
            }
        }

        foreach ($children as $child) {
            $style = $child->getAttribute('style');
            $isHidden = false;

            if ($style) {
                // visibility: hidden
                if (preg_match('/\bvisibility\s*:\s*hidden\b/i', $style)) {
                    $isHidden = true;
                }
                // fill-opacity: 0
                if (preg_match('/\bfill-opacity\s*:\s*0\b/i', $style)) {
                    $isHidden = true;
                }
            }

            // Auch als Attribut prüfen
            if ($child->getAttribute('visibility') === 'hidden') {
                $isHidden = true;
            }
            if ($child->getAttribute('fill-opacity') === '0') {
                $isHidden = true;
            }

            if ($isHidden) {
                $element->removeChild($child);
            } else {
                $this->removeHiddenElements($doc, $child);
            }
        }
    }

    /**
     * Wendet mask-fit (Skalierung mit Padding) auf ein SVG an via text-to-svg-server
     *
     * @param string $svgContent Das SVG das skaliert werden soll
     * @param float $paddingPercent Padding in Prozent (negativ = Vergrößerung über den Rand)
     * @return string Das skalierte SVG
     */
    public function applyMaskFit(string $svgContent, float $paddingPercent): string
    {
        try {
            $requestData = [
                'svgContent' => $svgContent,
                'paddingPercent' => $paddingPercent
            ];

            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\n",
                    'content' => json_encode($requestData),
                    'timeout' => 15,
                    'ignore_errors' => true
                ]
            ]);

            $response = @file_get_contents($this->textToSvgServerUrl . '/mask-fit', false, $context);

            if ($response === false) {
                $this->logger->warning('text-to-svg server not reachable for mask-fit, returning original SVG');
                return $svgContent;
            }

            $result = json_decode($response, true);

            if (!$result || !isset($result['svgContent'])) {
                $this->logger->warning('mask-fit returned invalid response, returning original SVG');
                return $svgContent;
            }

            $this->logger->info('mask-fit applied successfully', [
                'paddingPercent' => $paddingPercent
            ]);

            return $result['svgContent'];
        } catch (\Exception $e) {
            $this->logger->error('mask-fit failed', [
                'error' => $e->getMessage(),
                'paddingPercent' => $paddingPercent
            ]);
            return $svgContent;
        }
    }

    /**
     * Extrahiert ViewBox-Werte aus SVG
     */
    private function extractViewBox(string $svgContent): array
    {
        // Versuche viewBox-Attribut zu lesen
        if (preg_match('/viewBox=["\']([^"\']+)["\']/', $svgContent, $matches)) {
            $parts = preg_split('/[\s,]+/', trim($matches[1]));
            if (count($parts) >= 4) {
                return [
                    'x' => (float)$parts[0],
                    'y' => (float)$parts[1],
                    'width' => (float)$parts[2],
                    'height' => (float)$parts[3],
                ];
            }
        }

        // Fallback: width/height Attribute
        $width = 400;
        $height = 400;

        if (preg_match('/\bwidth=["\'](\d+(?:\.\d+)?)["\']/', $svgContent, $wm)) {
            $width = (float)$wm[1];
        }
        if (preg_match('/\bheight=["\'](\d+(?:\.\d+)?)["\']/', $svgContent, $hm)) {
            $height = (float)$hm[1];
        }

        return ['x' => 0, 'y' => 0, 'width' => $width, 'height' => $height];
    }

    /**
     * Erstellt ein standardisiertes amazon_svg Element-Array für den Order-Import.
     *
     * Die Dimensionen (width/height) kommen aus dem Template-Element des Produkts,
     * falls dort konfiguriert – sonst aus den Produkt-Gesamtdimensionen als Fallback.
     * padding_percent wird aus dem Template-Element übernommen, sofern gesetzt.
     *
     * @param \App\Entity\Product $product Das Produkt (für Dimensions-Fallback)
     * @param string $svgFilename Dateiname der SVG-Datei
     * @param string|null $svgContent Bereits konvertierter SVG-Inhalt (optional)
     * @param string|null $colorCode Farb-Code für die Gravur (optional)
     * @return array Fertiges amazon_svg Element-Array
     */
    public function createAmazonSvgElement(
        \App\Entity\Product $product,
        string $svgFilename,
        ?string $svgContent = null,
        ?string $colorCode = null
    ): array {
        // Template-Element vom Typ amazon_svg im Produkt suchen (für Dimensionen & padding_percent)
        $templateElement = null;
        foreach ($product->getElements() ?? [] as $productElement) {
            if (($productElement['type'] ?? '') === 'amazon_svg') {
                $templateElement = $productElement;
                break;
            }
        }

        // Dimensionen: Template-Element bevorzugen, sonst Produkt-Gesamtdimensionen
        $element = [
            'type' => 'amazon_svg',
            'label' => 'Amazon Content',
            'name' => 'Amazon SVG Content',
            'svg_filename' => $svgFilename,
            'width' => $templateElement['width'] ?? $product->getWidth(),
            'height' => $templateElement['height'] ?? $product->getHeight(),
            'top' => $templateElement['top'] ?? 0,
            'border_distance' => $templateElement['border_distance'] ?? 0,
            'side' => $templateElement['side'] ?? 1,
        ];

        // padding_percent aus Template-Element übernehmen (für Skalierungsanpassung des SVG-Inhalts)
        if ($templateElement !== null && isset($templateElement['padding_percent']) && $templateElement['padding_percent'] !== null) {
            $element['padding_percent'] = (float)$templateElement['padding_percent'];
        }

        // SVG-Content speichern (bereits konvertierte Pfade statt Text-Elemente)
        if ($svgContent !== null) {
            $element['svg_content'] = $svgContent;
        }

        // Farb-Code für Gravur
        if ($colorCode !== null) {
            $element['color'] = $colorCode;
        }

        return $element;
    }
}
