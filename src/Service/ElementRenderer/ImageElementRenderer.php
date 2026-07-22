<?php

namespace App\Service\ElementRenderer;

use App\Config\ProductElementTypes;
use App\Config\SvgMode;
use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Service\ImageService;
use App\Service\PositionCalculationService;
use App\Service\SvgGenerationService;
use App\Service\ColorService;
use App\Service\SvgTextConverterService;
use DOMDocument;

class ImageElementRenderer implements ElementRendererInterface
{
    private ImageService $imageService;
    private PositionCalculationService $positionCalculationService;
    private SvgGenerationService $svgGenerationService;
    private ColorService $colorService;
    private ?SvgTextConverterService $svgTextConverterService;

    public function __construct(
        ImageService $imageService,
        PositionCalculationService $positionCalculationService,
        SvgGenerationService $svgGenerationService,
        ColorService $colorService,
        ?SvgTextConverterService $svgTextConverterService = null
    ) {
        $this->imageService = $imageService;
        $this->positionCalculationService = $positionCalculationService;
        $this->svgGenerationService = $svgGenerationService;
        $this->colorService = $colorService;
        $this->svgTextConverterService = $svgTextConverterService;
    }

    /**
     * {@inheritdoc}
     */
    public function supports(string $elementType): bool
    {
        return $elementType === ProductElementTypes::Image->value;
    }

    /**
     * Skaliert das SVG-Bild basierend auf dem SVG-Modus und den gewünschten Dimensionen
     *
     * @param string $svgContent SVG-Inhalt
     * @param float $targetWidth Zielbreite in mm
     * @param float $targetHeight Zielhöhe in mm
     * @param SvgMode $svgMode SVG-Modus
     * @return array ['content' => string, 'width' => float, 'height' => float]
     */
    private function scaleImageForSvgMode(
        string $svgContent,
        float $targetWidth,
        float $targetHeight,
        SvgMode $svgMode
    ): array {
        $cleanedSvgContent = $this->imageService->getSanitizedSvg($svgContent);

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

    /**
     * {@inheritdoc}
     */
    public function render(
        array $element,
        Grid $grid,
        Product $product,
        OrderPosition $orderPosition,
        float $x,
        float $y,
        bool $isPreview = false
    ): string {
        // Position und verfügbaren Platz berechnen
        $positionData = $this->positionCalculationService->calculateElementPosition(
            $grid,
            $product,
            $x,
            $y,
            $element
        );

        // Prüfen ob SVG-Code oder normales Bild
        $svgCode = $element['svgcode'] ?? '';
        $imageName = $element['icon'] ?? '';
        
        if ($svgCode) {
            // SVG-Code direkt verwenden - Text-Elemente konvertieren (wenn Service verfügbar)
            if ($this->svgTextConverterService) {
                $svgCode = $this->svgTextConverterService->convertSvgTextToPaths($svgCode);
            }
            $imageData = [
                'content' => $svgCode,
                'preserve_original_color' => true // SVG-Code behält immer die ursprünglichen Farben
            ];
        } elseif ($imageName) {
            // Bild aus der Datenbank laden
            $user = $orderPosition->getOrderId()->getUser();
            $imageData = $this->imageService->loadImage($imageName, $user);
            
            if (!$imageData) {
                return '';
            }

            // Text-Elemente in SVG-Bildern konvertieren (wenn Service verfügbar)
            if ($this->svgTextConverterService && isset($imageData['content'])) {
                $imageData['content'] = $this->svgTextConverterService->convertSvgTextToPaths($imageData['content']);
            }
        } else {
            // Weder SVG-Code noch Bildname vorhanden
            return '';
        }

        // Entscheidungslogik für Farbüberschreibung
        // Prüfe zuerst das Element selbst, dann die Bilddaten
        $preserveOriginalColor = $element['preserve_original_color'] ?? $imageData['preserve_original_color'] ?? true;
        $colorOverride = null;

        if (!$preserveOriginalColor) {
            // Farbe aus Produktelement anwenden
            $elementColor = $element['color'] ?? '00';
            $user = $orderPosition->getOrderId()?->getUser();
            $colorMap = $this->colorService->getColorMap($user);
            $colorOverride = $colorMap[$elementColor] ?? '#000000';
        }

        // Bildgröße bestimmen
        $imageWidth = (float)($element['width'] ?? 20);
        $imageHeight = (float)($element['height'] ?? 20);

        // Bildgröße an den Arbeitsbereich anpassen
        $maxImageHeight = $imageHeight;

        $adjustedSize = $this->imageService->adjustImageSize(
            $imageWidth,
            $imageHeight,
            $positionData['availableWidth'],
            $positionData['availableHeight']
        );

        // SVG-Modus vom SvgGenerationService abrufen
        // (dieser wurde bereits im DocumentGenerationService gesetzt)
        $svgMode = $this->svgGenerationService->getSvgMode();
        
        $scaledImage = $this->scaleImageForSvgMode(
            $imageData['content'],
            $adjustedSize['width'],
            $adjustedSize['height'],
            $svgMode
        );

        // Finale Position für das skalierte Bild vom PositionCalculationService berechnen lassen
        $finalPosition = $this->positionCalculationService->calculateScaledImagePosition(
            $element,
            $positionData,
            $scaledImage['width'],
            $scaledImage['height'],
            $x,
            $y
        );

        $imageX = $finalPosition['imageX'];
        $imageY = $finalPosition['imageY'];

        // Für Transform-Modus: Spezielle Behandlung
        if ($svgMode === SvgMode::TRANSFORM && isset($scaledImage['scale'])) {
            $transformAttr = sprintf('translate(%f,%f) scale(%f)', 
                $imageX, 
                $imageY, 
                $scaledImage['scale']
            );
            
            if ($positionData['isVertical']) {
                $transformAttr .= sprintf(' rotate(90, %s, %s)',
                    $scaledImage['originalWidth'] / 2,
                    $scaledImage['originalHeight'] / 2
                );
            }
            
            return sprintf('<g transform="%s">%s</g>', $transformAttr, $scaledImage['content']);
        }

        // Transformationsattribut für Rotation (DPI-Modi)
        $transformAttr = null;
        if ($positionData['isVertical']) {
            $transformAttr = sprintf('rotate(90, %s, %s)',
                $imageX + ($scaledImage['width'] / 2),
                $imageY + ($scaledImage['height'] / 2)
            );
        }

        // SVG-Bild-Element erstellen (bereits korrekt skaliert)
        return $this->svgGenerationService->createImage(
            $colorOverride,
            $imageX,
            $imageY,
            $scaledImage['width'],
            $scaledImage['height'],
            $scaledImage['content'],
            $transformAttr
        );
    }
}
