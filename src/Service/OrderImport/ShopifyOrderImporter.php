<?php

namespace App\Service\OrderImport;

use App\Service\OrderImportService;
use App\Service\OrderImportResult;
use App\Entity\User;
use Psr\Log\LoggerInterface;

/**
 * Specialized adapter for Shopify order imports
 * Handles Shopify-specific data structure and line item properties
 */
class ShopifyOrderImporter
{
    public function __construct(
        private OrderImportService $orderImportService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Import Shopify orders with specialized processing
     */
    public function importOrders(array $shopifyOrders, User $user, array $options = []): OrderImportResult
    {
        $this->logger->info('Converting Shopify orders with line item properties processing', [
            'user_id' => $user->getUuid(),
            'order_count' => count($shopifyOrders)
        ]);

        $unifiedData = [
            'orders' => array_map([$this, 'convertShopifyOrder'], $shopifyOrders)
        ];

        // Use existing job from options instead of creating a new one
        return $this->orderImportService->importFromJson($unifiedData, $user, 'shopify', $options);
    }

    private function convertShopifyOrder(array $shopifyOrder): array
    {
        $unifiedOrder = [
            'external_id' => (string)$shopifyOrder['id'],
            'order_number' => $shopifyOrder['order_number'] ?? $shopifyOrder['name'],
            'channel' => 'shopify',
            'channel_name' => 'Shopify',
            'status' => 'toProcess',
            'customer' => [
                'firstname' => $shopifyOrder['customer']['first_name'] ?? '',
                'lastname' => $shopifyOrder['customer']['last_name'] ?? '',
                'email' => $shopifyOrder['customer']['email'] ?? ''
            ],
            'positions' => []
        ];

        if (isset($shopifyOrder['line_items'])) {
            foreach ($shopifyOrder['line_items'] as $lineItem) {
                // Provide better fallbacks for SKU and ensure external_product_id is present
                $sku = $lineItem['sku'] ?? '';
                $title = $lineItem['title'] ?? '';
                $externalProductId = $lineItem['product_id'] ?? null;

                // If no SKU, try to use title as SKU fallback (for better product matching)
                if (empty($sku) && !empty($title)) {
                    $sku = $this->generateSkuFromTitle($title);
                }

                $position = [
                    'sku' => $sku,
                    'title' => $title,
                    'price' => (float)($lineItem['price'] ?? 0),
                    'external_product_id' => $externalProductId ? (string)$externalProductId : null,
                    'external_reference' => isset($lineItem['id']) ? (string)$lineItem['id'] : null,
                    'elements' => []
                ];

                $this->logger->debug('Processing Shopify line item for order import', [
                    'line_item_id' => $lineItem['id'] ?? null,
                    'original_sku' => $lineItem['sku'] ?? null,
                    'title' => $title,
                    'final_sku' => $sku,
                    'external_product_id' => $externalProductId
                ]);

                // Shopify-specific: Convert line item properties to elements
                if (isset($lineItem['properties']) && is_array($lineItem['properties'])) {
                    foreach ($lineItem['properties'] as $property) {
                        if (!empty($property['value'])) {
                            $element = [
                                'name' => $this->normalizeElementName($property['name']),
                                'type' => 'text',
                                'text' => $property['value']
                            ];
                            $position['elements'][] = $element;
                        }
                    }
                }

                // Shopify-specific: Handle variant options
                if (isset($lineItem['variant_title']) && !empty($lineItem['variant_title'])) {
                    $element = [
                        'name' => 'variant',
                        'type' => 'text',
                        'text' => $lineItem['variant_title']
                    ];
                    $position['elements'][] = $element;
                }

                $unifiedOrder['positions'][] = $position;
            }
        }

        return $unifiedOrder;
    }

    private function normalizeElementName(string $name): string
    {
        // Convert property names to standardized element names
        $name = strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9_]/', '_', $name);
        $name = preg_replace('/_+/', '_', $name);
        $name = trim($name, '_');

        return $name ?: 'element_' . uniqid();
    }

    /**
     * Generate a SKU-like identifier from product title for better matching
     */
    private function generateSkuFromTitle(string $title): string
    {
        // Create a normalized version of the title that can be used for matching
        $normalized = strtoupper(trim($title));
        $normalized = preg_replace('/[^A-Z0-9\s]/', '', $normalized); // Remove special chars
        $normalized = preg_replace('/\s+/', '_', $normalized); // Replace spaces with underscores
        $normalized = substr($normalized, 0, 50); // Limit length

        return $normalized ?: 'SHOPIFY_ITEM_' . uniqid();
    }
}
