<?php

namespace App\Service;

use App\Entity\User;
use App\Entity\Product;
use App\Repository\ProductChannelRepository;
use Psr\Log\LoggerInterface;
use App\Service\AmazonSvgConverterService;

/**
 * Service zum Konvertieren von Amazon Customization JSON → Unified JSON Format
 */
class FileTransferOrderImporter
{
    public function __construct(
        private ProductChannelRepository $productChannelRepository,
        private ColorService $colorService,
        private FontService $fontService,
        private LoggerInterface $logger,
        private AmazonSvgConverterService $amazonSvgConverter
    ) {
    }

    /**
     * Konvertiert Amazon JSON zu Unified JSON Format
     *
     * @param array $amazonJson Amazon Customization Format  
     * @param User $user User für Product/Color Mapping
     * @param array $svgFiles Optional: SVG-Dateien aus der ZIP ['filename' => 'content']
     * @return array Unified JSON Format
     */
    public function convertToUnifiedJson(array $amazonJson, User $user, array $svgFiles = []): array
    {
        $orderId = $amazonJson['orderId'] ?? throw new \RuntimeException('orderId fehlt');
        $orderItemId = $amazonJson['orderItemId'] ?? throw new \RuntimeException('orderItemId fehlt');
        $asin = $amazonJson['asin'] ?? throw new \RuntimeException('asin fehlt');

        // Produkt via ASIN finden
        $productChannel = $this->productChannelRepository->findOneBy([
            'external_id' => $asin,
            'channel' => 'amazon', // Amazon ASIN
        ]);

        if (!$productChannel) {
            throw new \RuntimeException("Produkt mit ASIN {$asin} nicht gefunden");
        }

        $product = $productChannel->getProduct();

        // Prüfe, ob das Produkt dem User gehört
        if ($product->getUserId() !== $user) {
            throw new \RuntimeException("Produkt mit ASIN {$asin} gehört nicht User {$user->getEmailAddress()}");
        }

        // Prüfe ob Amazon SVG vorhanden ist
        $svgFilename = $this->amazonSvgConverter->extractSvgFilenameFromAmazonJson($amazonJson);

        if ($svgFilename) {
            // Verwende Amazon SVG Konvertierung
            $elements = $this->convertAmazonSvgToElements($amazonJson, $user, $product, $svgFilename, $svgFiles);
        } else {
            // Fallback: Extrahiere Customizations aus verschachtelter customizationData Struktur
            $customizationData = $amazonJson['customizationData'] ?? [];
            $elements = [];

            if (!empty($customizationData)) {
                // Rekursiv durch die verschachtelte Struktur navigieren
                $elements = $this->extractElementsFromCustomizationData($customizationData, $user);
            }
        }

        // Unified JSON Format (mit "orders" Array wie vom OrderImportService erwartet)
        $unifiedJson = [
            'orders' => [
                [
                    'order_id' => $orderId,
                    'order_number' => $orderId, // Required field
                    'external_id' => $orderItemId,
                    'channel' => 'amazon', // Channel auch auf Order-Ebene setzen
                    'positions' => [
                        [
                            'channel' => 'amazon', // Required für external_product_id
                            'external_product_id' => $asin,
                            'product_uuid' => $product->getUuid(),
                            'quantity' => 1,
                            'elements' => $elements,
                        ]
                    ],
                ]
            ]
        ];

        $this->logger->info('Amazon JSON zu Unified JSON konvertiert', [
            'order_id' => $orderId,
            'asin' => $asin,
            'elements_count' => count($elements),
        ]);

        return $unifiedJson;
    }

    /**
     * Extrahiert Elements aus verschachtelter customizationData Struktur
     */
    private function extractElementsFromCustomizationData(array $data, User $user, array $context = []): array
    {
        $elements = [];

        // Sammle Font und Color aus dem aktuellen Level
        $currentFont = null;
        $currentColor = null;

        if (isset($data['type']) && $data['type'] === 'FontCustomization') {
            $currentFont = $data['fontSelection']['family'] ?? null;
        }

        if (isset($data['type']) && $data['type'] === 'ColorCustomization') {
            $currentColor = $data['colorSelection']['value'] ?? null;
        }

        // Merge mit Parent-Context
        $context = array_merge($context, array_filter([
            'font' => $currentFont,
            'color' => $currentColor,
        ]));

        // Wenn TextCustomization gefunden, erstelle Element
        if (isset($data['type']) && $data['type'] === 'TextCustomization') {
            $element = $this->createTextElement($data, $context, $user);
            if ($element) {
                $elements[] = $element;
            }
        }

        // Wenn ImageCustomization gefunden, erstelle Element
        if (isset($data['type']) && $data['type'] === 'ImageCustomization') {
            $element = $this->createImageElement($data, $context, $user);
            if ($element) {
                $elements[] = $element;
            }
        }

        // Rekursiv durch children navigieren
        if (isset($data['children']) && is_array($data['children'])) {
            foreach ($data['children'] as $child) {
                $childElements = $this->extractElementsFromCustomizationData($child, $user, $context);
                $elements = array_merge($elements, $childElements);
            }
        }

        return $elements;
    }

    /**
     * Erstellt Text-Element aus TextCustomization
     */
    private function createTextElement(array $data, array $context, User $user): ?array
    {
        $inputValue = $data['inputValue'] ?? '';
        $label = $data['label'] ?? $data['name'] ?? 'Text';

        if (empty($inputValue)) {
            return null; // Ignoriere leere Texte
        }

        $element = [
            'type' => 'text',
            'label' => $label,
            'text' => $inputValue,
        ];

        // Font aus Context
        if (isset($context['font'])) {
            $font = $this->fontService->findByName($context['font'], $user);
            if ($font) {
                $element['font'] = $font->getUuid();
            } else {
                $this->logger->warning('Font nicht gefunden', [
                    'font_family' => $context['font'],
                    'user' => $user->getEmailAddress(),
                ]);
            }
        }

        // Color aus Context
        if (isset($context['color'])) {
            $colorCode = $this->mapColorHexToCode($context['color'], $user);
            if ($colorCode) {
                $element['color'] = $colorCode;
            } else {
                $this->logger->warning('Color Code nicht gefunden für Hex', [
                    'hex' => $context['color'],
                    'user' => $user->getEmailAddress(),
                ]);
            }
        }

        return $element;
    }

    /**
     * Erstellt Image-Element aus ImageCustomization
     */
    private function createImageElement(array $data, array $context, User $user): ?array
    {
        $imageUrl = $data['imageUrl'] ?? null;
        $label = $data['label'] ?? $data['name'] ?? 'Image';

        if (empty($imageUrl)) {
            return null; // Ignoriere leere Bilder
        }

        $element = [
            'type' => 'image',
            'label' => $label,
            'image_url' => $imageUrl,
        ];

        // Color aus Context
        if (isset($context['color'])) {
            $colorCode = $this->mapColorHexToCode($context['color'], $user);
            if ($colorCode) {
                $element['color'] = $colorCode;
            }
        }

        return $element;
    }

    /**
     * Konvertiert Text Customization (alte Methode - deprecated)
     */
    private function convertTextCustomization(array $customization, User $user): array
    {
        $inputValue = $customization['inputValue'] ?? '';
        $label = $customization['label'] ?? 'Text';

        $element = [
            'type' => 'text',
            'label' => $label,
            'text' => $inputValue,
        ];

        // Font Customization (falls vorhanden)
        if (isset($customization['fontCustomization'])) {
            $fontFamily = $customization['fontCustomization']['fontSelection']['family'] ?? null;
            if ($fontFamily) {
                $font = $this->fontService->findByName($fontFamily, $user);
                if ($font) {
                    $element['font'] = $font->getUuid();
                } else {
                    $this->logger->warning('Font nicht gefunden', [
                        'font_family' => $fontFamily,
                        'user' => $user->getEmailAddress(),
                    ]);
                }
            }
        }

        // Color Customization (falls vorhanden)
        if (isset($customization['colorCustomization'])) {
            $colorHex = $customization['colorCustomization']['colorSelection']['hex'] ?? null;
            if ($colorHex) {
                $colorCode = $this->mapColorHexToCode($colorHex, $user);
                if ($colorCode) {
                    $element['color'] = $colorCode;
                } else {
                    $this->logger->warning('Color Code nicht gefunden für Hex', [
                        'hex' => $colorHex,
                        'user' => $user->getEmailAddress(),
                    ]);
                }
            }
        }

        return $element;
    }

    /**
     * Konvertiert Image Customization
     */
    private function convertImageCustomization(array $customization, User $user): array
    {
        $imageUrl = $customization['imageUrl'] ?? null;
        $label = $customization['label'] ?? 'Image';

        $element = [
            'type' => 'image',
            'label' => $label,
        ];

        // Image URL (wird später heruntergeladen und in Image Entity gespeichert)
        if ($imageUrl) {
            $element['image_url'] = $imageUrl;
        }

        // Color Customization (falls vorhanden)
        if (isset($customization['colorCustomization'])) {
            $colorHex = $customization['colorCustomization']['colorSelection']['hex'] ?? null;
            if ($colorHex) {
                $colorCode = $this->mapColorHexToCode($colorHex, $user);
                if ($colorCode) {
                    $element['color'] = $colorCode;
                }
            }
        }

        return $element;
    }

    /**
     * Mapped Amazon Hex Color zu Color Code
     *
     * WICHTIG: Amazon gibt Hex (#ffffff), wir brauchen Color Code (\"00\")
     */
    private function mapColorHexToCode(string $hex, User $user): ?string
    {
        // Normalisiere Hex-Format
        $hex = strtoupper($hex);
        if (!str_starts_with($hex, '#')) {
            $hex = '#' . $hex;
        }

        // Suche Color mit diesem Hex-Wert
        $colors = $this->colorService->getAccessibleColors($user);

        foreach ($colors as $color) {
            if (strtoupper($color->getHexValue()) === $hex) {
                return $color->getCode();
            }
        }

        // Fallback: Finde ähnlichste Farbe (optional)
        // Für jetzt: null zurückgeben wenn nicht gefunden
        $this->logger->warning('Keine exakte Color-Übereinstimmung gefunden', [
            'hex' => $hex,
            'user' => $user->getEmailAddress(),
        ]);

        return null;
    }

    /**
     * Konvertiert Amazon Order mit SVG zu einem amazon_svg Element
     *
     * @param array $amazonJson Das Amazon JSON
     * @param User $user User für Konvertierung
     * @param Product $product Das Produkt für Dimensionen
     * @param string $svgFilename Name der SVG-Datei in der ZIP
     * @return array Array mit einem amazon_svg Element
     */
    private function convertAmazonSvgToElements(
        array $amazonJson,
        User $user,
        Product $product,
        string $svgFilename,
        array $svgFiles = []
    ): array {
        $this->logger->info('Converting Amazon order with SVG', [
            'svg_filename' => $svgFilename,
            'product' => $product->getName(),
            'user' => $user->getEmailAddress()
        ]);

        // SVG-Content aus svgFiles holen (falls verfügbar)
        $svgContent = $svgFiles[$svgFilename] ?? null;

        // SVG Text-Elemente zu Pfaden konvertieren (opentype.js via text-to-svg-server)
        if ($svgContent) {
            $this->logger->info('Converting Amazon SVG text to paths before import', [
                'svg_filename' => $svgFilename
            ]);
            $conversionResult = $this->amazonSvgConverter->convertAmazonSvgTextToPaths($svgContent, $user);
            if ($conversionResult['success'] && isset($conversionResult['svgContent'])) {
                $svgContent = $conversionResult['svgContent'];
                $this->logger->info('Amazon SVG text-to-paths conversion done', [
                    'texts_converted' => $conversionResult['textCount'] ?? 0,
                    'converted' => $conversionResult['converted'] ?? false
                ]);
            } else {
                $this->logger->warning('Amazon SVG text-to-paths conversion failed, using original', [
                    'error' => $conversionResult['error'] ?? 'unknown'
                ]);
            }
        }

        // Erste verfügbare Farbe ermitteln
        $colorMap = $this->colorService->getColorMap($user);
        $firstColorCode = array_key_first($colorMap) ?: null;

        // Amazon SVG Element erstellen (Template-Dimensionen + padding_percent via AmazonSvgConverterService)
        $element = $this->amazonSvgConverter->createAmazonSvgElement(
            $product,
            $svgFilename,
            $svgContent ?: null,
            $firstColorCode
        );

        $this->logger->info('Created amazon_svg element', [
            'svg_filename' => $svgFilename,
            'dimensions' => sprintf('%.1f x %.1f mm', $product->getWidth(), $product->getHeight()),
            'color_code' => $firstColorCode ?? 'none'
        ]);

        return [$element];
    }

    /**
     * Batch-Konvertierung mehrerer Orders
     */
    public function convertMultiple(array $amazonJsons, User $user, array $svgFiles = []): array
    {
        $results = [];
        $errors = [];

        foreach ($amazonJsons as $amazonJson) {
            try {
                $results[] = $this->convertToUnifiedJson($amazonJson, $user, $svgFiles);
            } catch (\Exception $e) {
                $orderId = $amazonJson['orderId'] ?? 'unknown';
                $errors[$orderId] = $e->getMessage();
                $this->logger->error('Fehler bei Order-Konvertierung', [
                    'order_id' => $orderId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'success' => $results,
            'errors' => $errors,
        ];
    }
}
