<?php

namespace App\Service\ElementRenderer;

use App\Config\ProductElementTypes;
use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Service\AmazonSvgConverterService;
use Psr\Log\LoggerInterface;

/**
 * Element Renderer für Amazon SVG Inhalte
 *
 * Verarbeitet amazon_svg Elemente und konvertiert sie zu clipped SVG-Inhalten
 * mit Produkt-spezifischen Dimensionen
 */
class AmazonSvgElementRenderer implements ElementRendererInterface
{
    private AmazonSvgConverterService $amazonSvgConverter;
    private LoggerInterface $logger;

    public function __construct(
        AmazonSvgConverterService $amazonSvgConverter,
        LoggerInterface $logger
    ) {
        $this->amazonSvgConverter = $amazonSvgConverter;
        $this->logger = $logger;
    }

    public function supports(string $elementType): bool
    {
        return $elementType === ProductElementTypes::AmazonSvg->value;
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
        try {
            $productWidth = (float)($element['width'] ?? $product->getWidth());
            $productHeight = (float)($element['height'] ?? $product->getHeight());

            // Extrahiere SVG-Content aus Element oder lade von Datei
            $amazonSvgContent = $this->getAmazonSvgContent($element, $orderPosition);

            if (empty($amazonSvgContent)) {
                $this->logger->warning('Amazon SVG content is empty', [
                    'element' => $element,
                    'order_position' => $orderPosition->getUuid()
                ]);

                if ($isPreview) {
                    return $this->renderPlaceholder($x, $y, $productWidth, $productHeight, $element);
                }

                return '';
            }

            $user = $orderPosition->getOrderId()->getUser();
            $targetColorCode = $element['color'] ?? null;

            $this->logger->info('Rendering Amazon SVG element', [
                'product_dimensions' => "{$productWidth}mm x {$productHeight}mm",
                'position' => "{$x}, {$y}",
                'color_code' => $targetColorCode,
                'is_preview' => $isPreview
            ]);

            // Skalierungsfaktor aus Element-Konfiguration lesen (default: 0 = kein Padding)
            $paddingPercent = (float)($element['padding_percent'] ?? 0);

            // Konvertiere Amazon SVG zu Produkt-SVG (inkl. mask-fit VOR Clipping)
            $conversionResult = $this->amazonSvgConverter->convertAmazonSvgToProduct(
                $amazonSvgContent,
                $productWidth,
                $productHeight,
                $user,
                $targetColorCode,
                $paddingPercent
            );

            if (!$conversionResult['success']) {
                $this->logger->error('Amazon SVG conversion failed', [
                    'error' => $conversionResult['error'],
                    'element' => $element
                ]);

                // Fallback: Zeige Fehler-Rechteck in Preview
                if ($isPreview) {
                    return $this->renderErrorFallback($x, $y, $productWidth, $productHeight);
                }

                return '';
            }

            $convertedSvg = $conversionResult['svgContent'];
            $this->logger->info('Amazon SVG conversion successful', [
                'converted_texts' => $conversionResult['convertedTexts'] ?? 0
            ]);

            // Positioniere das konvertierte SVG im Grid
            return $this->positionSvgInGrid($convertedSvg, $x, $y, $element, $productWidth, $productHeight);
        } catch (\Exception $e) {
            $this->logger->error('Amazon SVG element rendering failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'element' => $element
            ]);

            // Fallback für Preview
            if ($isPreview) {
                return $this->renderErrorFallback($x, $y, $productWidth, $productHeight);
            }

            return '';
        }
    }

    /**
     * Extrahiert SVG-Content aus Element oder lädt von Datei
     */
    private function getAmazonSvgContent(array $element, OrderPosition $orderPosition): string
    {
        // Zuerst prüfen ob SVG-Content direkt im Element gespeichert ist
        if (isset($element['svg_content']) && !empty($element['svg_content'])) {
            return $element['svg_content'];
        }

        // Falls SVG-Dateiname vorhanden ist, könnte hier aus einem Cache geladen werden
        if (isset($element['svg_filename'])) {
            $this->logger->info('Amazon SVG filename found but no content cached', [
                'svg_filename' => $element['svg_filename'],
                'order_position' => $orderPosition->getUuid()
            ]);

            // TODO: Implement SVG file loading from cache/storage
            // For now, return empty as SVG content should be processed during import
            return '';
        }

        $this->logger->warning('No Amazon SVG content or filename found in element', [
            'element_keys' => array_keys($element),
            'order_position' => $orderPosition->getUuid()
        ]);

        return '';
    }

    /**
     * Positioniert das konvertierte SVG im Grid-Koordinatensystem
     *
     * Verwendet ein nested <svg> Element, damit die viewBox-Clipping-Transformation
     * des Amazon SVGs korrekt angewendet wird.
     */
    private function positionSvgInGrid(string $convertedSvg, float $x, float $y, array $element, float $productWidth, float $productHeight): string
    {
        $topOffset = (float)($element['top'] ?? 0);
        $leftOffset = (float)($element['border_distance'] ?? 0);

        $finalX = $x + $leftOffset;
        $finalY = $y + $topOffset;

        // ViewBox aus dem konvertierten SVG extrahieren (enthält das Clipping-Fenster)
        $viewBox = '';
        if (preg_match('/viewBox=["\']([^"\']+)["\']/', $convertedSvg, $vbMatches)) {
            $viewBox = $vbMatches[1];
        }

        // Inneren SVG-Inhalt extrahieren
        if (!preg_match('/<svg[^>]*>(.*)<\/svg>/s', $convertedSvg, $matches)) {
            $this->logger->warning('Could not extract inner content from converted SVG');
            return '';
        }

        $svgInnerContent = $matches[1];

        // Nested <svg> Element mit korrekter Position und viewBox verwenden.
        // So bleibt die viewBox-Clipping-Transformation erhalten, die das Amazon SVG
        // auf die Produktdimensionen zuschneidet.
        return sprintf(
            '<svg x="%.4f" y="%.4f" width="%.4f" height="%.4f" viewBox="%s" preserveAspectRatio="xMidYMid meet">%s</svg>',
            $finalX,
            $finalY,
            $productWidth,
            $productHeight,
            htmlspecialchars($viewBox, ENT_QUOTES),
            $svgInnerContent
        );
    }

    /**
     * Rendert einen Platzhalter für die Vorschau, wenn kein SVG-Content vorhanden ist
     */
    private function renderPlaceholder(float $x, float $y, float $width, float $height, array $element): string
    {
        $topOffset = (float)($element['top'] ?? 0);
        $leftOffset = (float)($element['border_distance'] ?? 0);

        $finalX = $x + $leftOffset;
        $finalY = $y + $topOffset;

        return sprintf(
            '<g transform="translate(%.4f, %.4f)">
                <text x="%.4f" y="%.4f" font-family="Arial" font-size="6" fill="rgb(139 92 246)" text-anchor="middle" dominant-baseline="middle">
                    Amazon Custom Element
                </text>
            </g>',
            $finalX,
            $finalY,
            $width / 2,
            $height / 2
        );
    }

    /**
     * Rendert ein Fehler-Fallback-Rechteck für Preview
     */
    private function renderErrorFallback(float $x, float $y, float $width, float $height): string
    {
        return sprintf(
            '<g transform="translate(%.2f, %.2f)">
                <rect x="0" y="0" width="%.2f" height="%.2f" 
                      fill="none" stroke="red" stroke-width="1" stroke-dasharray="2,2"/>
                <text x="%.2f" y="%.2f" font-family="Arial" font-size="8" fill="red" text-anchor="middle">
                    Amazon SVG
                </text>
                <text x="%.2f" y="%.2f" font-family="Arial" font-size="6" fill="red" text-anchor="middle">
                    Conversion Error
                </text>
            </g>',
            $x,
            $y,
            $width,
            $height,
            $width / 2,
            $height / 2 - 2,
            $width / 2,
            $height / 2 + 6
        );
    }
}
