<?php

namespace App\Service\OrderImport;

use App\Service\OrderImportService;
use App\Service\OrderImportResult;
use App\Entity\User;
use Psr\Log\LoggerInterface;

/**
 * Specialized adapter for Amazon order imports
 * Handles Amazon MWS/SP-API data structure
 */
class AmazonOrderImporter
{
    public function __construct(
        private OrderImportService $orderImportService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Import Amazon orders with specialized processing
     */
    public function importOrders(array $amazonOrders, User $user, array $options = []): OrderImportResult
    {
        $this->logger->info('Converting Amazon orders with MWS/SP-API structure processing', [
            'user_id' => $user->getUuid(),
            'order_count' => count($amazonOrders)
        ]);

        $unifiedData = [
            'orders' => array_map([$this, 'convertAmazonOrder'], $amazonOrders)
        ];

        return $this->orderImportService->importFromJson($unifiedData, $user, 'amazon', $options);
    }

    private function convertAmazonOrder(array $amazonOrder): array
    {
        $unifiedOrder = [
            'external_id' => (string)$amazonOrder['AmazonOrderId'],
            'order_number' => (string)$amazonOrder['AmazonOrderId'],
            'channel' => 'amazon',
            'channel_name' => 'Amazon',
            'status' => 'toProcess',
            'customer' => [
                'firstname' => $amazonOrder['BuyerInfo']['BuyerName'] ?? '',
                'lastname' => '',
                'email' => $amazonOrder['BuyerInfo']['BuyerEmail'] ?? ''
            ],
            'positions' => []
        ];

        // Amazon-specific: Process order items
        if (isset($amazonOrder['OrderItems'])) {
            foreach ($amazonOrder['OrderItems'] as $amazonItem) {
                $position = [
                    'sku' => $amazonItem['SellerSKU'] ?? '',
                    'title' => $amazonItem['Title'] ?? '',
                    'price' => (float)($amazonItem['ItemPrice']['Amount'] ?? 0),
                    'external_product_id' => $amazonItem['ASIN'] ?? '',
                    'external_reference' => $amazonItem['OrderItemId'] ?? '',
                    'elements' => []
                ];

                // Amazon-specific: Handle gift wrap and messages
                if (isset($amazonItem['GiftWrapLevel']) && !empty($amazonItem['GiftWrapLevel'])) {
                    $element = [
                        'name' => 'gift_wrap_level',
                        'type' => 'text',
                        'text' => $amazonItem['GiftWrapLevel']
                    ];
                    $position['elements'][] = $element;
                }

                if (isset($amazonItem['GiftMessageText']) && !empty($amazonItem['GiftMessageText'])) {
                    $element = [
                        'name' => 'gift_message',
                        'type' => 'text',
                        'text' => $amazonItem['GiftMessageText']
                    ];
                    $position['elements'][] = $element;
                }

                // Amazon-specific: Handle product info
                if (isset($amazonItem['ProductInfo']) && is_array($amazonItem['ProductInfo'])) {
                    foreach ($amazonItem['ProductInfo'] as $key => $value) {
                        if (!empty($value)) {
                            $element = [
                                'name' => $this->normalizeElementName($key),
                                'type' => 'text',
                                'text' => (string)$value
                            ];
                            $position['elements'][] = $element;
                        }
                    }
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
