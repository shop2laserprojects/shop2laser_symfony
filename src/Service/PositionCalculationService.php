<?php

namespace App\Service;

use App\Config\GridOrientations;
use App\Config\ProductElementTypes;
use App\Entity\Grid;
use App\Entity\Product;

class PositionCalculationService
{
    /**
     * Berechnet die Position eines Elements basierend auf Grid, Produkt und Ausrichtung
     *
     * @param Grid $grid Das Grid
     * @param Product $product Das Produkt
     * @param float $x Basis-X-Koordinate
     * @param float $y Basis-Y-Koordinate
     * @param array $element Das Element mit Konfiguration
     * @return array Berechnete Positionen und Eigenschaften
     */
    public function calculateElementPosition(
        Grid $grid,
        Product $product,
        float $x,
        float $y,
        array $element
    ): array {
        $isVertical = $grid->getProductOrientation() === GridOrientations::Vertical;
        $productWidth = $isVertical ? $product->getHeight() : $product->getWidth();
        $productHeight = $isVertical ? $product->getWidth() : $product->getHeight();

        $elementWidth = $isVertical ? $element['height'] : $element['width'];
        $elementHeight = $isVertical ? $element['width'] : $element['height'];

        // Element-Eigenschaften
        $isRightAligned = ($element['alignment'] ?? 'left') === 'right';
        $isCenterAligned = ($element['alignment'] ?? 'left') === 'center';
        $verticalAlignment = $element['vertical_alignment'] ?? 'top';
        $marginLeft = (float)($element['border_distance'] ?? 0);
        $topOffset = (float)($element['top'] ?? 0);

        // Berechne X-Position basierend auf Ausrichtung und Orientierung
        $textX = $this->calculateXPosition(
            $x,
            $elementWidth,
            $marginLeft,
            $isRightAligned,
            $isCenterAligned,
            $isVertical
        );

        // Berechne Y-Position mit vertikaler Ausrichtung
        $textY = $this->calculateYPosition(
            $y,
            $topOffset,
            $elementHeight,
            $verticalAlignment,
            $isVertical,
            (int)($element['font_size'] ?? 12)
        );

        if ($element['type'] === ProductElementTypes::Image->value) {
            if ($isRightAligned) {
                $textX -= $element['width'];
            } elseif ($isCenterAligned) {

                $textX -= ($element['width']/2);
            }
        }

        // Text-Anker basierend auf Ausrichtung
        $anchor = $isRightAligned ? "end" : ($isCenterAligned ? "middle" : "start");

        // Transformationsattribut für Rotation bei vertikaler Ausrichtung
        $rotateText = $isVertical
            ? sprintf('transform="rotate(90, %s, %s)"', $textX, $textY)
            : '';

        // Verfügbaren Platz berechnen
        $availableSpace = $this->calculateAvailableSpace(
            $isVertical,
            $elementWidth,
            $elementHeight,
            $marginLeft
        );

        return [
            'textX' => $textX,
            'textY' => $textY,
            'anchor' => $anchor,
            'rotateText' => $rotateText,
            'availableWidth' => $availableSpace['width'],
            'availableHeight' => $availableSpace['height'],
            'isVertical' => $isVertical,
            'productWidth' => $productWidth,
            'productHeight' => $productHeight,
        ];
    }

    /**
     * Berechnet die X-Position eines Elements
     */
    private function calculateXPosition(
        float $x,
        float $productWidth,
        float $marginLeft,
        bool $isRightAligned,
        bool $isCenterAligned,
        bool $isVertical
    ): float {
        if ($isRightAligned) {
            // Bei Rechtshänderstiften: Arbeitsbereich von rechts ausrichten
            return $x + $productWidth + $marginLeft;
        }

        if ($isCenterAligned) {
            // Bei mittiger Ausrichtung: Text in der Mitte des Arbeitsbereichs platzieren
            return $x + ($productWidth / 2) + $marginLeft;
        }

        // Bei Linkshänderstiften: Arbeitsbereich von links ausrichten
        return $x + $marginLeft;
    }

    /**
     * Berechnet die Y-Position eines Elements basierend auf vertikaler Ausrichtung
     */
    private function calculateYPosition(
        float $y,
        float $topOffset,
        float $productHeight,
        string $verticalAlignment,
        bool $isVertical,
        int $fontSize
    ): float {
        $baseY = $y + $topOffset;

        // Bei vertikaler Grid-Orientierung verwende die ursprüngliche Logik
        if ($isVertical) {
            return $baseY + $productHeight / 2 + ($fontSize / 3);
        }

        // Für horizontale Grid-Orientierung: Vertikale Ausrichtung anwenden
        $availableHeight = $productHeight;
        
        switch ($verticalAlignment) {
            case 'bottom':
                return $baseY + $availableHeight - ($fontSize / 2);
            case 'middle':
                return $baseY + ($availableHeight / 2);
            case 'top':
            default:
                return $baseY + ($fontSize / 2);
        }
    }

    /**
     * Berechnet den verfügbaren Platz für ein Element
     */
    private function calculateAvailableSpace(
        bool $isVertical,
        float $productWidth,
        float $productHeight,
        float $marginLeft
    ): array {
        if ($isVertical) {
            return [
                'width' => $productHeight,
                'height' => $productWidth
            ];
        }

        return [
            'width' => $productWidth,
            'height' => $productHeight
        ];
    }

    /**
     * Berechnet die finale Position für ein skaliertes Bild-Element
     *
     * @param array $element Das Element mit Konfiguration
     * @param array $positionData Bereits berechnete Positionsdaten
     * @param float $scaledWidth Skalierte Bildbreite
     * @param float $scaledHeight Skalierte Bildhöhe
     * @param float $x Basis-X-Koordinate
     * @param float $y Basis-Y-Koordinate
     * @return array Finale Bildposition
     */
    public function calculateScaledImagePosition(
        array $element,
        array $positionData,
        float $scaledWidth,
        float $scaledHeight,
        float $x,
        float $y
    ): array {
        // Horizontale Positionierung
        $horizontalAlignment = $element['alignment'] ?? 'left';
        $leftOffset = $element['left'] ?? 0;
        $originalWidth = (float)($element['width'] ?? 20);
        
        $baseX = $positionData['textX'] + $leftOffset;
        
        // Korrektur für die Differenz zwischen ursprünglicher und skalierter Größe
        switch ($horizontalAlignment) {
            case 'right':
                $imageX = $baseX + $originalWidth - $scaledWidth;
                break;
            case 'center':
                $imageX = $baseX + ($originalWidth / 2) - ($scaledWidth / 2);
                break;
            case 'left':
            default:
                $imageX = $baseX;
                break;
        }

        // Vertikale Positionierung
        $verticalAlignment = $element['vertical_alignment'] ?? 'top';
        $topOffset = $element['top'] ?? 0;
        $originalHeight = (float)($element['height'] ?? 20);
        
        $baseY = $y + $topOffset;

        switch ($verticalAlignment) {
            case 'bottom':
                $imageY = $baseY + $originalHeight - $scaledHeight;
                break;
            case 'middle':
                $imageY = $baseY + ($originalHeight / 2) - ($scaledHeight / 2);
                break;
            case 'top':
            default:
                $imageY = $baseY;
                break;
        }

        return [
            'imageX' => $imageX,
            'imageY' => $imageY
        ];
    }

    /**
     * Berechnet die Position für ein Bild-Element
     *
     * @param float $textX X-Position des zugehörigen Textes
     * @param float $textY Y-Position des zugehörigen Textes
     * @param float $textWidth Breite des Textes
     * @param float $fontSize Schriftgröße
     * @param float $imageSize Bildgröße
     * @param string $imagePosition Position des Bildes (left/right)
     * @param string $alignment Ausrichtung (left/center/right)
     * @param float $textImageGap Abstand zwischen Text und Bild
     * @param float $productWidth Produktbreite
     * @return array Berechnete Bildposition
     */
    public function calculateImagePosition(
        float $textX,
        float $textY,
        float $textWidth,
        float $fontSize,
        float $imageSize,
        string $imagePosition = 'right',
        string $alignment = 'left',
        float $textImageGap = 10,
        float $productWidth = 0
    ): array {
        $isCenterAligned = $alignment === 'center';
        $isRightAligned = $alignment === 'right';

        // Bestimme die tatsächliche Position des Bildes
        $isImageLeft = $isCenterAligned
            ? ($imagePosition === 'left')
            : (($isRightAligned)
                ? ($imagePosition === 'right')
                : ($imagePosition === 'left'));

        // Berechne die X-Position des Bildes
        if ($isCenterAligned) {
            // Bei mittiger Ausrichtung
            $centerX = $textX; // Bei mittiger Ausrichtung ist textX bereits die Mitte

            // Berechne die Gesamtbreite des Elements (Text + Bild + Abstand)
            $totalWidth = $textWidth + $imageSize + $textImageGap;

            // Berechne die Startposition für das gesamte Element, sodass es zentriert ist
            $elementStartX = $centerX - ($totalWidth / 2);

            if ($isImageLeft) {
                // Bild links, Text rechts
                $imageX = $elementStartX;
                // Wir geben die neue Text-X-Position zurück, damit der Renderer sie verwenden kann
                $textX = $elementStartX + $imageSize + $textImageGap;
            } else {
                // Bild rechts, Text links
                $textX = $elementStartX;
                $imageX = $elementStartX + $textWidth + $textImageGap;
            }
        } else {
            if ($isRightAligned) {
                // Bei rechtsbündiger Ausrichtung
                if ($isImageLeft) {
                    // Bild links vom Text
                    $imageX = $textX - $textWidth - $imageSize - $textImageGap;
                } else {
                    // Bild rechts vom Text
                    $imageX = $textX + $textImageGap;
                }
            } else {
                // Bei linksbündiger Ausrichtung
                if ($isImageLeft) {
                    // Bild links vom Text
                    $imageX = $textX - $imageSize - $textImageGap;
                } else {
                    // Bild rechts vom Text
                    $imageX = $textX + $textWidth + $textImageGap;
                }
            }
        }

        // Y-Position des Bildes
        $imageY = $textY - $fontSize / 2;

        return [
            'imageX' => $imageX,
            'imageY' => $imageY,
            'isImageLeft' => $isImageLeft,
            'textX' => $textX // Neue Text-X-Position zurückgeben
        ];
    }
}
