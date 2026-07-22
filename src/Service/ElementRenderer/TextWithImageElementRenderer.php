<?php

namespace App\Service\ElementRenderer;

use App\Config\ProductElementTypes;
use App\Config\SvgMode;
use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Service\ColorService;
use App\Service\FontService;
use App\Service\ImageService;
use App\Service\PositionCalculationService;
use App\Service\SvgGenerationService;
use App\Service\TextToSvgService;
use App\Service\SvgTextConverterService;
use Psr\Log\LoggerInterface;
use DOMDocument;

class TextWithImageElementRenderer implements ElementRendererInterface
{
    private FontService $fontService;
    private ImageService $imageService;
    private PositionCalculationService $positionCalculationService;
    private SvgGenerationService $svgGenerationService;
    private TextToSvgService $textToSvgService;
    private ColorService $colorService;
    private SvgTextConverterService $svgTextConverterService;
    private LoggerInterface $logger;

    public function __construct(
        FontService $fontService,
        ImageService $imageService,
        PositionCalculationService $positionCalculationService,
        SvgGenerationService $svgGenerationService,
        TextToSvgService $textToSvgService,
        ColorService $colorService,
        SvgTextConverterService $svgTextConverterService,
        LoggerInterface $logger
    ) {
        $this->fontService = $fontService;
        $this->imageService = $imageService;
        $this->positionCalculationService = $positionCalculationService;
        $this->svgGenerationService = $svgGenerationService;
        $this->textToSvgService = $textToSvgService;
        $this->colorService = $colorService;
        $this->svgTextConverterService = $svgTextConverterService;
        $this->logger = $logger;
    }

    public function supports(string $elementType): bool
    {
        return $elementType === ProductElementTypes::TextWithImage->value;
    }

    /**
     * Skaliert das SVG-Bild basierend auf dem SVG-Modus und den gewünschten Dimensionen
     *
     * @param string $svgContent SVG-Inhalt
     * @param float $targetWidth Zielbreite in mm
     * @param float $targetHeight Zielhöhe in mm
     * @return array ['content' => string, 'width' => float, 'height' => float]
     */
    private function scaleImageForSvgMode(
        string $svgContent,
        float $targetWidth,
        float $targetHeight
    ): array {
        $cleanedSvgContent = $this->imageService->getSanitizedSvg($svgContent);
        $svgMode = $this->svgGenerationService->getSvgMode();

        if ($svgMode === SvgMode::TRANSFORM) {
            // Transform Modus - Skalierung über Transform-Attribut
            preg_match('/width="([0-9.]+)"/', $cleanedSvgContent, $widthMatches);
            preg_match('/height="([0-9.]+)"/', $cleanedSvgContent, $heightMatches);

            $originalWidth = (float)($widthMatches[1] ?? 100);
            $originalHeight = (float)($heightMatches[1] ?? 100);

            $scaleX = $targetWidth / $originalWidth;
            $scaleY = $targetHeight / $originalHeight;
            $scale = min($scaleX, $scaleY);

            $scaledWidth = $originalWidth * $scale;
            $scaledHeight = $originalHeight * $scale;

            return [
                'content' => $cleanedSvgContent,
                'width' => $scaledWidth,
                'height' => $scaledHeight,
                'scale' => $scale,
                'originalWidth' => $originalWidth,
                'originalHeight' => $originalHeight
            ];
        }

        // DPI-basierte Modi (72 oder 96)
        $doc = new DOMDocument();
        $doc->loadXML($cleanedSvgContent);
        $svgElement = $doc->getElementsByTagName('svg')->item(0);

        if (!$svgElement) {
            return [
                'content' => $cleanedSvgContent,
                'width' => $targetWidth,
                'height' => $targetHeight
            ];
        }

        $originalWidth = $svgElement->getAttribute('width');
        $originalHeight = $svgElement->getAttribute('height');

        $originalWidth = (float)preg_replace('/[^0-9.]/', '', $originalWidth ?: '100');
        $originalHeight = (float)preg_replace('/[^0-9.]/', '', $originalHeight ?: '100');

        // DPI-Faktor basierend auf Modus
        $pxToMm = ($svgMode === SvgMode::DPI_96) ?
            0.264583333 : // 25.4 / 96
            0.2645833333; // 25.4 / 72

        $originalWidthMm = $originalWidth * $pxToMm;
        $originalHeightMm = $originalHeight * $pxToMm;

        $scaleX = $targetWidth / $originalWidthMm;
        $scaleY = $targetHeight / $originalHeightMm;
        $scale = min($scaleX, $scaleY);

        $scaledWidth = $originalWidthMm * $scale;
        $scaledHeight = $originalHeightMm * $scale;

        // ViewBox für korrekte Skalierung setzen
        $svgElement->setAttribute('viewBox', "0 0 $originalWidth $originalHeight");
        $svgElement->setAttribute('width', $scaledWidth . 'mm');
        $svgElement->setAttribute('height', $scaledHeight . 'mm');

        return [
            'content' => $doc->saveXML($doc->documentElement),
            'width' => $scaledWidth,
            'height' => $scaledHeight
        ];
    }

    public function render(
        array $element,
        Grid $grid,
        Product $product,
        OrderPosition $orderPosition,
        float $x,
        float $y,
        bool $isPreview = false
    ): string {
        $svg = '';

        $text = trim((string)($element['text'] ?? ''));
        $limit = null;
        if (\array_key_exists('max_chars', $element)) {
            $raw = $element['max_chars'];
            if ($raw !== null && $raw !== '' && \is_numeric($raw)) {
                $limit = (int)$raw;
            }
        }
        if ($limit !== null && $limit > 0) {
            $text = \mb_substr($text, 0, $limit, 'UTF-8');
        }

        if ($text === '') {
            return '';
        }

        $elementWidth = (float)($element['width'] ?? $product->getWidth());
        $elementHeight = (float)($element['height'] ?? $product->getHeight());

        $imagePosition = $element['image_position'] ?? 'right';
        $alignment = $element['alignment'] ?? 'left';

        $imageName = $element['icon'] ?? '';
        $hasImage = !empty($imageName);

        $imageSize = $hasImage ? $elementHeight : 0;

        $textGap = $hasImage ? 3 : 0;
        $availableWidth = $elementWidth - $imageSize - $textGap;
        $availableHeight = $elementHeight;

        $initialFontSize = (float)($element['font_size'] ?? 12);
        $fontName = $element['font'] ?? 'Go Noto Kurrent-Regular';

        $user = $orderPosition->getOrderId()->getUser();

        // Prüfen, ob Text Zeilenumbrüche enthält (Multi-Line Support)
        $isMultiLine = str_contains($text, "\n");

        try {
            $fontSize = $initialFontSize;
            $textWidth = 0;
            $textColor = '';

            if ($isMultiLine) {
                // Multi-Line Rendering
                $multiLineResult = $this->textToSvgService->convertMultiLineTextToSvgPaths(
                    $text,
                    $fontName,
                    $initialFontSize,
                    $availableWidth,
                    $availableHeight,
                    1,
                    $user,
                    true,
                    1.2 // Line-height Faktor
                );

                $fontSize = $multiLineResult['fontSize'];
                $element['font_size'] = $fontSize;
                $textWidth = $multiLineResult['maxWidth'];

                // Get colors from the ColorService
                $colorMap = $this->colorService->getColorMap($user);
                $textColor = $colorMap[$element['color'] ?? '00'] ?? '#000000';
            } else {
                // Single-Line Rendering (bisherige Logik)
                $svgResult = $this->textToSvgService->calculateFittingSvgFontSize(
                    $text,
                    $fontName,
                    $initialFontSize,
                    $availableWidth,
                    $availableHeight,
                    1,
                    $user
                );

                $fontSize = $svgResult['fontSize'];
                $pathData = $svgResult['pathData'] ?? null;
                $usePath = is_string($pathData) && $pathData !== '';
                $element['font_size'] = $fontSize;

                // Get colors from the ColorService
                $user = $orderPosition->getOrderId()?->getUser();
                $colorMap = $this->colorService->getColorMap($user);
                $textColor = $colorMap[$element['color'] ?? '00'] ?? '#000000';
                $textWidth = $svgResult['bbox']['width'];
            }
        } catch (\Exception $e) {
            $this->logger->error('Text-to-SVG conversion failed in TextWithImage element, no fallback available', [
                'text' => $text,
                'fontName' => $fontName,
                'fontSize' => $initialFontSize,
                'error' => $e->getMessage()
            ]);

            throw new \RuntimeException(
                'Text-to-SVG conversion failed. The text server may be unavailable. ' .
                'Please try again in 1-2 minutes. ' .
                'Original error: ' . $e->getMessage(),
                0,
                $e
            );
        }

        // Position und verfügbaren Platz berechnen
        $positionData = $this->positionCalculationService->calculateElementPosition(
            $grid,
            $product,
            $x,
            $y,
            $element
        );

        $verticalAlignment = $element['vertical_alignment'] ?? 'top';
        $baseY = $y + ($element['top'] ?? 0);

        // Bestimme ob Bild links oder rechts vom Text steht (direkt aus image_position)
        $isImageLeft = ($imagePosition === 'left');

        // Basis-Position für Berechnungen (vor SVG-Anpassung)
        $baseTextX = $positionData['textX'];

        // Bild-Position berechnen (gleich für Single-Line und Multi-Line)
        if ($alignment === 'center') {
            $totalWidth = $textWidth + $imageSize + $textGap;
            $centerX = $baseTextX;
            $startX = $centerX - ($totalWidth / 2);

            if ($isImageLeft) {
                $adjustedImageX = $startX;
                $textX = $startX + $imageSize + $textGap;
            } else {
                $textX = $startX;
                $adjustedImageX = $startX + $textWidth + $textGap;
            }
        } elseif ($alignment === 'right') {
            if ($isImageLeft) {
                $textX = $baseTextX;
                $adjustedImageX = $textX - $textWidth - $imageSize - $textGap;
            } else {
                $adjustedImageX = $baseTextX - $imageSize;
                $textX = $adjustedImageX - $textGap;
            }
        } else {
            $textX = $baseTextX;
            if ($isImageLeft) {
                $textX += $imageSize + $textGap;
                $adjustedImageX = $baseTextX;
            } else {
                $adjustedImageX = $textX + $textWidth + $textGap;
            }
        }

        // Y-Position des Bildes: Am oberen Rand des Elements positionieren
        $adjustedImageY = $y + ($element['top'] ?? 0);

        // Text-Rendering: Unterscheide zwischen Multi-Line und Single-Line
        if ($isMultiLine) {
            // Multi-Line Text-Rendering
            // Verwende die gleiche vereinfachte Logik wie TextElementRenderer
            $totalHeight = $multiLineResult['totalHeight'];
            $lineSpacing = $multiLineResult['lineSpacing'];
            
            // Erstelle eine "virtuelle" BBox für den gesamten Multi-Line Block
            $firstLineBbox = $multiLineResult['lines'][0]['bbox'];
            $virtualBbox = [
                'y' => $firstLineBbox['y'],  // Y-Offset der ersten Zeile
                'height' => $totalHeight,     // Gesamthöhe aller Zeilen
            ];
            
            // Verwende die vereinheitlichte calculateVerticalPosition Methode
            $startY = $this->textToSvgService->calculateVerticalPosition(
                ['bbox' => $virtualBbox],
                $baseY,
                $availableHeight,
                $verticalAlignment
            );

            $currentY = $startY;

            foreach ($multiLineResult['lines'] as $lineResult) {
                $pathData = $lineResult['pathData'] ?? null;
                $usePath = is_string($pathData) && $pathData !== '';

                if (!$usePath) {
                    $currentY += $lineSpacing;
                    continue;
                }

                $lineTextX = $textX;
                $lineTextY = $currentY; // currentY ist die Baseline

                // Horizontale Ausrichtung für diese Zeile
                if ($alignment === 'right') {
                    $lineTextX -= $lineResult['bbox']['width'];
                } elseif ($alignment === 'center') {
                    $lineTextX -= $lineResult['bbox']['width'] / 2;
                }

                $transformAttr = null;
                if ($positionData['isVertical']) {
                    $transformAttr = sprintf('rotate(90, %s, %s)', $lineTextX, $lineTextY);
                }

                $svg .= $this->svgGenerationService->createPath(
                    $lineTextX,
                    $lineTextY,
                    $pathData,
                    $textColor,
                    $transformAttr
                );

                $currentY += $lineSpacing;
            }
        } else {
            // Single-Line Text-Rendering (bisherige Logik)
            $textY = $this->textToSvgService->calculateVerticalPosition(
                $svgResult,
                $baseY,
                $availableHeight,
                $verticalAlignment
            );

            $usePath = is_string($pathData) && $pathData !== '';

            // SVG-Pfad-Anpassung für rechte Ausrichtung
            if ($usePath && $alignment === 'right') {
                $textX -= $svgResult['bbox']['width'];
            }

            $transformAttr = null;
            if ($positionData['isVertical']) {
                $transformAttr = sprintf('rotate(90, %s, %s)', $textX, $textY);
            }

            if (!$usePath) {
                $this->logger->info('Renderer(TextWithImage) using SVG text fallback (no pathData)', [
                    'fontName' => $fontName,
                    'fontSize' => $fontSize,
                    'error' => $svgResult['error'] ?? null,
                    'bbox' => $svgResult['bbox'] ?? null,
                ]);
            }

            if ($usePath) {
                $svg .= $this->svgGenerationService->createPath(
                    $textX,
                    $textY,
                    $pathData,
                    $textColor,
                    $transformAttr
                );
            } else {
                $anchor = $positionData['anchor'] ?? 'middle';
                $svg .= $this->svgGenerationService->createText(
                    $textX,
                    $textY,
                    $text,
                    $fontName,
                    $fontSize,
                    $textColor,
                    $anchor,
                    $transformAttr
                );
            }
        }

        // Bild aus der Datenbank laden
        $imageName = $element['icon'] ?? '';
        if ($imageName) {
            $imageData = $this->imageService->loadImage($imageName, $user);

            if ($imageData) {
                // Text-Elemente in SVG-Bildern konvertieren
                if (isset($imageData['content'])) {
                    $imageData['content'] = $this->svgTextConverterService->convertSvgTextToPaths(
                        $imageData['content']
                    );
                }
                
                // Entscheidungslogik für Farbüberschreibung beim Bild
                $preserveOriginalColor = $imageData['preserve_original_color'] ?? true;
                $imageColorOverride = null;

                if (!$preserveOriginalColor) {
                    $elementColor = $element['color'] ?? '00';
                    $user = $orderPosition->getOrderId()?->getUser();
                    $colorMap = $this->colorService->getColorMap($user);
                    $imageColorOverride = $colorMap[$elementColor] ?? '#000000';
                }

                // SVG-Modus-basierte Skalierung verwenden
                $scaledImage = $this->scaleImageForSvgMode(
                    $imageData['content'],
                    $imageSize,
                    $imageSize
                );

                // Für Transform-Modus: Spezielle Behandlung
                $svgMode = $this->svgGenerationService->getSvgMode();
                if ($svgMode === \App\Config\SvgMode::TRANSFORM && isset($scaledImage['scale'])) {
                    $transformAttr = sprintf('translate(%f,%f) scale(%f)',
                        $adjustedImageX,
                        $adjustedImageY,
                        $scaledImage['scale']
                    );

                    if ($positionData['isVertical']) {
                        $transformAttr .= sprintf(' rotate(90, %s, %s)',
                            $scaledImage['originalWidth'] / 2,
                            $scaledImage['originalHeight'] / 2
                        );
                    }

                    $imageContent = $scaledImage['content'];
                    if ($imageColorOverride) {
                        // Farbüberschreibung für Transform-Modus
                        $imageContent = preg_replace('/stroke\s*:\s*#[0-9a-fA-F]{3,6}/i', 'stroke:' . $imageColorOverride, $imageContent);
                        $imageContent = preg_replace('/fill\s*:\s*#[0-9a-fA-F]{3,6}/i', 'fill:' . $imageColorOverride, $imageContent);
                        if (strpos($imageContent, 'fill=') === false && strpos($imageContent, 'stroke=') === false) {
                            $imageContent = preg_replace('/<svg([^>]*?)>/i', '<svg$1 fill="' . $imageColorOverride . '">', $imageContent);
                        }
                    }

                    $svg .= sprintf('<g transform="%s">%s</g>', $transformAttr, $imageContent);
                } else {
                    // DPI-Modi: Standard-Behandlung
                    $imageTransformAttr = null;
                    if ($positionData['isVertical']) {
                        $imageTransformAttr = sprintf('rotate(90, %s, %s)',
                            $adjustedImageX + ($scaledImage['width'] / 2),
                            $adjustedImageY + ($scaledImage['height'] / 2)
                        );
                    }

                    // SVG-Bild-Element erstellen (bereits korrekt skaliert)
                    $svg .= $this->svgGenerationService->createImage(
                        $imageColorOverride,
                        $adjustedImageX,
                        $adjustedImageY,
                        $scaledImage['width'],
                        $scaledImage['height'],
                        $scaledImage['content'],
                        $imageTransformAttr
                    );
                }
            }
        }

        return $svg;
    }

}
