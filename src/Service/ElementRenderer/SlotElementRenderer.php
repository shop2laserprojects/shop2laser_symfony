<?php

namespace App\Service\ElementRenderer;

use App\Config\ProductElementTypes;
use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Service\SvgGenerationService;
use App\Service\ColorService;

class SlotElementRenderer implements ElementRendererInterface
{
    private SvgGenerationService $svgGenerationService;
    private ColorService $colorService;

    public function __construct(
        SvgGenerationService $svgGenerationService,
        ColorService $colorService
    ) {
        $this->svgGenerationService = $svgGenerationService;
        $this->colorService = $colorService;
    }

    /**
     * {@inheritdoc}
     */
    public function supports(string $elementType): bool
    {
        return $elementType === ProductElementTypes::Slot->value;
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
        // Slot-Dimensionen aus dem Element
        $slotWidth = (float)($element['width'] ?? 10);
        $slotHeight = (float)($element['height'] ?? 10);

        // Position berechnen
        $slotX = $x + (float)($element['border_distance'] ?? 0);
        $slotY = $y + (float)($element['top'] ?? 0);

        // Für Vorschau: dezentes Blau verwenden, sonst Cut-Color aus dem Element
        if ($isPreview) {
            $color = '#60A5FA'; // Dezentes Blau für Vorschau
        } else {
            $user = $orderPosition->getOrderId()?->getUser();
            $colorMap = $this->colorService->getColorMap($user);
            $color = $colorMap[$element['color'] ?? '00'] ?? '#000000';
        }

        // Slot als Rechteck zeichnen
        return $this->svgGenerationService->createRect(
            $slotX,
            $slotY,
            $slotWidth,
            $slotHeight,
            $color,
            'none'
        );
    }
}
