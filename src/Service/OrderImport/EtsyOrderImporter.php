<?php

namespace App\Service\OrderImport;

use App\Service\OrderImportService;
use App\Service\OrderImportResult;
use App\Entity\User;
use Psr\Log\LoggerInterface;

/**
 * Specialized adapter for Etsy order imports
 * Handles Etsy-specific data structure with transactions and variations
 */
class EtsyOrderImporter
{
    public function __construct(
        private OrderImportService $orderImportService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Import Etsy orders with specialized processing
     */
    public function importOrders(array $etsyOrders, User $user, array $options = []): OrderImportResult
    {
        $this->logger->info('Converting Etsy orders with transactions and variations processing', [
            'user_id' => $user->getUuid(),
            'order_count' => count($etsyOrders)
        ]);

        $unifiedData = [
            'orders' => array_map([$this, 'convertEtsyOrder'], $etsyOrders)
        ];

        return $this->orderImportService->importFromJson($unifiedData, $user, 'etsy', $options);
    }

    private function convertEtsyOrder(array $etsyOrder): array
    {
        $unifiedOrder = [
            'external_id' => (string)$etsyOrder['receipt_id'],
            'order_number' => (string)$etsyOrder['receipt_id'],
            'channel' => 'etsy',
            'channel_name' => 'Etsy',
            'status' => 'toProcess',
            'customer' => [
                'firstname' => $etsyOrder['name'] ?? '',
                'lastname' => '',
                'email' => $etsyOrder['buyer_email'] ?? ''
            ],
            'positions' => []
        ];

        if (isset($etsyOrder['transactions'])) {
            foreach ($etsyOrder['transactions'] as $transaction) {
                $position = [
                    'sku' => $transaction['listing']['sku'] ?? '',
                    'title' => $transaction['title'] ?? '',
                    'price' => (float)($transaction['price'] ?? 0),
                    'external_product_id' => (string)$transaction['listing_id'],
                    'external_reference' => (string)$transaction['transaction_id'],
                    'elements' => []
                ];

                // Etsy-specific: Convert variations to elements
                if (isset($transaction['variations']) && is_array($transaction['variations'])) {
                    foreach ($transaction['variations'] as $variation) {
                        if (!empty($variation['formatted_value'])) {
                            $element = [
                                'name' => $this->normalizeElementName($variation['formatted_name']),
                                'type' => 'text',
                                'text' => $variation['formatted_value']
                            ];
                            $position['elements'][] = $element;
                        }
                    }
                }

                // Etsy-specific: Handle personalization if present
                if (isset($transaction['personalization']) && !empty($transaction['personalization'])) {
                    $element = [
                        'name' => 'personalization',
                        'type' => 'text',
                        'text' => $transaction['personalization']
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
}
