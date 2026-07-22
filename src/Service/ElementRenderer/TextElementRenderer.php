<?php

namespace App\Service\ElementRenderer;

use App\Config\ProductElementTypes;
use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Service\ColorService;
use App\Service\FontService;
use App\Service\PositionCalculationService;
use App\Service\SvgGenerationService;
use App\Service\TextToSvgService;
use Psr\Log\LoggerInterface;

class TextElementRenderer implements ElementRendererInterface
{
    private FontService $fontService;
    private PositionCalculationService $positionCalculationService;
    private SvgGenerationService $svgGenerationService;
    private TextToSvgService $textToSvgService;
    private ColorService $colorService;
    private LoggerInterface $logger;

    public function __construct(
        FontService $fontService,
        PositionCalculationService $positionCalculationService,
        SvgGenerationService $svgGenerationService,
        TextToSvgService $textToSvgService,
        ColorService $colorService,
        LoggerInterface $logger
    ) {
        $this->fontService = $fontService;
        $this->positionCalculationService = $positionCalculationService;
        $this->svgGenerationService = $svgGenerationService;
        $this->textToSvgService = $textToSvgService;
        $this->colorService = $colorService;
        $this->logger = $logger;
    }

    public function supports(string $elementType): bool
    {
        return $elementType === ProductElementTypes::Text->value;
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
        // Text vorbereiten
        $text = $this->prepareText($element);
        if ($text === '') {
            return '';
        }

        // Element-Dimensionen
        $availableWidth = (float)($element['width'] ?? $product->getWidth());
        $availableHeight = (float)($element['height'] ?? $product->getHeight());
        $initialFontSize = (float)($element['font_size'] ?? 12);
        $fontName = $element['font'] ?? 'Go Noto Kurrent-Regular';
        $user = $orderPosition->getOrderId()->getUser();

        try {
            // Multi-Line oder Single-Line?
            if (str_contains($text, "\n")) {
                return $this->renderMultiLine(
                    $text, $fontName, $initialFontSize,
                    $availableWidth, $availableHeight,
                    $element, $grid, $product, $x, $y, $user
                );
            }

            return $this->renderSingleLine(
                $text, $fontName, $initialFontSize,
                $availableWidth, $availableHeight,
                $element, $grid, $product, $x, $y, $user
            );

        } catch (\Exception $e) {
            $this->logger->error('Text-to-SVG conversion failed', [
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
    }

    private function prepareText(array $element): string
    {
        $text = trim((string)($element['text'] ?? ''));
        
        // Character limit
        if (\array_key_exists('max_chars', $element)) {
            $limit = (int)($element['max_chars'] ?? 0);
            if ($limit > 0) {
                $text = \mb_substr($text, 0, $limit, 'UTF-8');
            }
        }
        
        return $text;
    }

    private function renderMultiLine(
        string $text,
        string $fontName,
        float $initialFontSize,
        float $availableWidth,
        float $availableHeight,
        array &$element,
        Grid $grid,
        Product $product,
        float $x,
        float $y,
        $user
    ): string {
        // Text zu Pfaden konvertieren
        $multiLineResult = $this->textToSvgService->convertMultiLineTextToSvgPaths(
            $text, $fontName, $initialFontSize,
            $availableWidth, $availableHeight,
            1, $user, true, 1.2
        );

        $element['font_size'] = $multiLineResult['fontSize'];

        // Gemeinsame Setup-Daten
        $colorMap = $this->colorService->getColorMap($user);
        $textColor = $colorMap[$element['color'] ?? '00'] ?? '#000000';
        
        $positionData = $this->positionCalculationService->calculateElementPosition(
            $grid, $product, $x, $y, $element
        );

        $alignment = $element['alignment'] ?? 'left';
        $verticalAlignment = $element['vertical_alignment'] ?? 'top';
        $baseY = $y + ($element['top'] ?? 0);

        // Vertikale Position berechnen (virtuelle BBox für gesamten Block)
        $firstLineBbox = $multiLineResult['lines'][0]['bbox'];
        $virtualBbox = [
            'y' => $firstLineBbox['y'],
            'height' => $multiLineResult['totalHeight'],
        ];
        
        $currentY = $this->textToSvgService->calculateVerticalPosition(
            ['bbox' => $virtualBbox],
            $baseY,
            $availableHeight,
            $verticalAlignment
        );

        // Alle Zeilen rendern
        $svg = '';
        $lineSpacing = $multiLineResult['lineSpacing'];

        foreach ($multiLineResult['lines'] as $lineResult) {
            $pathData = $lineResult['pathData'] ?? null;
            
            if (!is_string($pathData) || $pathData === '') {
                $currentY += $lineSpacing;
                continue;
            }

            // Position für diese Zeile
            $textX = $this->calculateHorizontalPosition(
                $positionData['textX'],
                $lineResult['bbox']['width'],
                $alignment
            );

            $transformAttr = $positionData['isVertical'] 
                ? sprintf('rotate(90, %s, %s)', $textX, $currentY)
                : null;

            $svg .= $this->createPathOutput(
                $textX, $currentY, $pathData, $textColor, $transformAttr
            );

            $currentY += $lineSpacing;
        }

        return $svg;
    }

    private function renderSingleLine(
        string $text,
        string $fontName,
        float $initialFontSize,
        float $availableWidth,
        float $availableHeight,
        array &$element,
        Grid $grid,
        Product $product,
        float $x,
        float $y,
        $user
    ): string {
        // Text zu Pfad konvertieren
        $svgResult = $this->textToSvgService->calculateFittingSvgFontSize(
            $text, $fontName, $initialFontSize,
            $availableWidth, $availableHeight,
            1, $user
        );

        $element['font_size'] = $svgResult['fontSize'];
        $pathData = $svgResult['pathData'] ?? null;
        $usePath = is_string($pathData) && $pathData !== '';

        // Gemeinsame Setup-Daten
        $colorMap = $this->colorService->getColorMap($user);
        $textColor = $colorMap[$element['color'] ?? '00'] ?? '#000000';
        
        $positionData = $this->positionCalculationService->calculateElementPosition(
            $grid, $product, $x, $y, $element
        );

        $alignment = $element['alignment'] ?? 'left';
        $verticalAlignment = $element['vertical_alignment'] ?? 'top';
        $baseY = $y + ($element['top'] ?? 0);

        // Positionen berechnen
        $textX = $this->calculateHorizontalPosition(
            $positionData['textX'],
            $svgResult['bbox']['width'],
            $alignment
        );

        $textY = $this->textToSvgService->calculateVerticalPosition(
            $svgResult,
            $baseY,
            $availableHeight,
            $verticalAlignment
        );

        $transformAttr = $positionData['isVertical']
            ? sprintf('rotate(90, %s, %s)', $textX, $textY)
            : null;

        // Pfad oder Fallback-Text rendern
        if ($usePath) {
            return $this->createPathOutput(
                $textX, $textY, $pathData, $textColor, $transformAttr
            );
        }

        // Fallback: SVG Text-Element
        $this->logger->info('Renderer using SVG text fallback (no pathData)', [
            'fontName' => $fontName,
            'fontSize' => $svgResult['fontSize'],
            'error' => $svgResult['error'] ?? null,
        ]);

        $anchor = match ($alignment) {
            'right' => 'end',
            'center' => 'middle',
            default => 'start',
        };

        $out = $this->svgGenerationService->createText(
            $textX, $textY, $text, $fontName,
            $svgResult['fontSize'], $textColor,
            $anchor, $transformAttr
        );

        return \is_array($out) ? (string)($out['content'] ?? $out['svg'] ?? $out[0] ?? '') : (string)$out;
    }

    private function calculateHorizontalPosition(float $baseX, float $width, string $alignment): float
    {
        return match ($alignment) {
            'right' => $baseX - $width,
            'center' => $baseX - ($width / 2),
            default => $baseX,
        };
    }

    private function createPathOutput(
        float $x,
        float $y,
        string $pathData,
        string $color,
        ?string $transformAttr
    ): string {
        $out = $this->svgGenerationService->createPath($x, $y, $pathData, $color, $transformAttr);
        return \is_array($out) ? (string)($out['content'] ?? $out['svg'] ?? $out[0] ?? '') : (string)$out;
    }
}
