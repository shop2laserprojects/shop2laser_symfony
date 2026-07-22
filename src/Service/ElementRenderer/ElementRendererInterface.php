<?php

namespace App\Service\ElementRenderer;

use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Product;

interface ElementRendererInterface
{
    /**
     * Prüft, ob der Renderer für den angegebenen Elementtyp zuständig ist
     *
     * @param string $elementType Elementtyp
     * @return bool True, wenn der Renderer zuständig ist
     */
    public function supports(string $elementType): bool;

    /**
     * Rendert ein Element und gibt den SVG-Code zurück
     *
     * @param array $element Element-Konfiguration
     * @param Grid $grid Grid
     * @param Product $product Produkt
     * @param OrderPosition $orderPosition Bestellposition
     * @param float $x X-Koordinate
     * @param float $y Y-Koordinate
     * @param bool $isPreview Vorschaumodus
     * @return string SVG-Code
     */
    public function render(
        array $element,
        Grid $grid,
        Product $product,
        OrderPosition $orderPosition,
        float $x,
        float $y,
        bool $isPreview = false
    ): string;
}
