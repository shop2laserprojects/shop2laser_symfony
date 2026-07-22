<?php

namespace App\Service\ElementRenderer;

use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Product;

class ElementRendererRegistry
{
    /**
     * @var ElementRendererInterface[]
     */
    private array $renderers = [];

    /**
     * Fügt einen Renderer zur Registry hinzu
     *
     * @param ElementRendererInterface $renderer Der Renderer
     */
    public function addRenderer(ElementRendererInterface $renderer): void
    {
        $this->renderers[] = $renderer;
    }

    /**
     * Findet den passenden Renderer für einen Elementtyp
     *
     * @param string $elementType Elementtyp
     * @return ElementRendererInterface|null Der passende Renderer oder null, wenn keiner gefunden wurde
     */
    public function getRenderer(string $elementType): ?ElementRendererInterface
    {
        foreach ($this->renderers as $renderer) {
            if ($renderer->supports($elementType)) {
                return $renderer;
            }
        }

        return null;
    }

    /**
     * Rendert ein Element mit dem passenden Renderer
     *
     * @param array $element Element-Konfiguration
     * @param Grid $grid Grid
     * @param Product $product Produkt
     * @param OrderPosition $orderPosition Bestellposition
     * @param float $x X-Koordinate
     * @param float $y Y-Koordinate
     * @param bool $isPreview Vorschaumodus
     * @return string SVG-Code oder leerer String, wenn kein passender Renderer gefunden wurde
     */
    public function renderElement(
        array $element,
        Grid $grid,
        Product $product,
        OrderPosition $orderPosition,
        float $x,
        float $y,
        bool $isPreview = false
    ): string {
        $elementType = $element['type'] ?? '';
        $renderer = $this->getRenderer($elementType);

        if ($renderer) {
            return $renderer->render($element, $grid, $product, $orderPosition, $x, $y, $isPreview);
        }

        return '';
    }
}
