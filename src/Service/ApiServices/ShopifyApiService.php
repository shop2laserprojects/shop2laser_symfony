<?php

namespace App\Service\ApiServices;

use App\Config\OrderStatuses;
use App\Entity\ApiCredential;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Entity\ProductChannel;
use App\Entity\ProductType;
use App\Entity\User;
use App\Repository\ApiCredentialRepository;
use App\Repository\ProductRepository;
use App\Repository\UserRepository;
use App\Service\UuidService;
use DateTime;
use Exception;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ShopifyApiService
{
    private ?HttpClientInterface $client = null;
    private string $graphqlEndpoint;
    private const API_VERSION = '2023-10';

    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private UserRepository $userRepository,
        private ProductRepository $productRepository,
        private LoggerInterface $logger,
        private UuidService $uuidService
    ) {
    }

    public function initialize(ApiCredential $credential): bool
    {
        // Extract the shop URL from the additional parameters
        if (!isset($credential->getAdditionalParams()['url'])) {
            $this->logger->error('Shopify credentials missing shop URL');
            return false;
        }

        $shopUrl = $credential->getAdditionalParams()['url'];
        // Remove any protocol if present
        $shopUrl = preg_replace('#^https?://#', '', $shopUrl);
        // Ensure URL ends with .myshopify.com
        if (!preg_match('/\.myshopify\.com$/', $shopUrl)) {
            $shopUrl .= '.myshopify.com';
        }

        // Set GraphQL endpoint
        $this->graphqlEndpoint = "https://{$shopUrl}/admin/api/" . self::API_VERSION . "/graphql.json";

        // Get the access token from the additional parameters or password field
        $token = $credential->getAdditionalParams()['token'] ?? null;

        // If token is not in additionalParams, try to get it from the password field
        if (!$token) {
            $token = $credential->getPassword();
        }

        if (!$token) {
            $this->logger->info('Shopify credentials missing access token');
            return false;
        }

        $this->client = HttpClient::create([
            'headers' => [
                'X-Shopify-Access-Token' => $token,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ]
        ]);

        return true;
    }

    public function initializeForUser(string $userId): bool
    {
        // Find the user by UUID
        $user = $this->userRepository->find($userId);
        if (!$user) {
            $this->logger->error('User not found with UUID: ' . $userId);
            return false;
        }

        // Find credentials for this user and service
        $credential = $this->apiCredentialRepository->findByUserAndService($user, 'shopify');
        if (!$credential) {
            $this->logger->info('No Shopify credentials found for user ' . $userId);
            return false;
        }

        return $this->initialize($credential);
    }

    public function testConnection(): bool
    {
        if (!$this->client) {
            $this->logger->error('Shopify client not initialized');
            return false;
        }

        try {
            // Simple GraphQL query to test connection
            $query = <<<'GRAPHQL'
            {
              shop {
                name
              }
            }
            GRAPHQL;

            $response = $this->executeGraphQLQuery($query);

            if (isset($response['data']['shop']['name'])) {
                $this->logger->info('Shopify connection test successful');
                return true;
            } else {
                $this->logger->error('Shopify connection test failed: Invalid response');
                return false;
            }
        } catch (Exception $e) {
            $this->logger->error('Shopify connection test failed: ' . $e->getMessage());
            return false;
        }
    }

    private function executeGraphQLQuery(string $query, array $variables = []): array
    {
        if (!$this->client) {
            throw new RuntimeException('Shopify client not initialized');
        }

        $payload = ['query' => $query];
        if (!empty($variables)) {
            $payload['variables'] = $variables;
        }

        $response = $this->client->request('POST', $this->graphqlEndpoint, [
            'json' => $payload
        ]);

        $data = $response->toArray();

        if (isset($data['errors'])) {
            $errorMessages = array_map(function ($error) {
                return $error['message'] ?? 'Unknown GraphQL error';
            }, $data['errors']);

            $this->logger->error('GraphQL errors: ' . implode(', ', $errorMessages));
            throw new RuntimeException('GraphQL request failed: ' . implode(', ', $errorMessages));
        }

        return $data;
    }

    public function findOrderByNumberWithDebug(string $orderNumber): array
    {
        $debug = [
            'original_input' => $orderNumber,
            'queries_tried' => []
        ];

        if (!$this->client) {
            $this->logger->error('Shopify client not initialized');
            return ['order' => null, 'debug' => $debug];
        }

        try {
            // Remove # if present at the beginning
            $orderNumber = ltrim($orderNumber, '#');
            $debug['cleaned_input'] = $orderNumber;

            // GraphQL query to find order by name (order number)
            // Note: We don't request customer data to avoid PII restrictions
            $graphqlQuery = <<<'GRAPHQL'
            query FindOrderByNumber($query: String!) {
              orders(first: 1, query: $query) {
                edges {
                  node {
                    id
                    name
                    createdAt
                    lineItems(first: 50) {
                      edges {
                        node {
                          id
                          title
                          quantity
                          sku
                          customAttributes {
                            key
                            value
                          }
                        }
                      }
                    }
                  }
                }
              }
            }
            GRAPHQL;

            // Try different search strategies

            // 1. Search by order name with # prefix (like #1001)
            $query1 = "name:#{$orderNumber}";
            $variables = ['query' => $query1];
            $debug['queries_tried'][] = ['query' => $query1, 'type' => 'name_with_hash'];

            try {
                $response = $this->executeGraphQLQuery($graphqlQuery, $variables);
                $debug['queries_tried'][count($debug['queries_tried']) - 1]['response'] =
                    isset($response['data']['orders']['edges']) ? count(
                            $response['data']['orders']['edges']
                        ) . ' results' : 'no results';
            } catch (Exception $e) {
                $debug['queries_tried'][count($debug['queries_tried']) - 1]['error'] = $e->getMessage();
            }

            // 2. If not found, try without the # prefix
            if (empty($response['data']['orders']['edges'])) {
                $query2 = "name:{$orderNumber}";
                $variables = ['query' => $query2];
                $debug['queries_tried'][] = ['query' => $query2, 'type' => 'name_without_hash'];

                try {
                    $response = $this->executeGraphQLQuery($graphqlQuery, $variables);
                    $debug['queries_tried'][count($debug['queries_tried']) - 1]['response'] =
                        isset($response['data']['orders']['edges']) ? count(
                                $response['data']['orders']['edges']
                            ) . ' results' : 'no results';
                } catch (Exception $e) {
                    $debug['queries_tried'][count($debug['queries_tried']) - 1]['error'] = $e->getMessage();
                }
            }

            // 3. If still not found and the number is long (likely an ID), search by ID
            if (empty($response['data']['orders']['edges']) && strlen($orderNumber) > 8) {
                // For GraphQL, we need to use the full GID format
                $gid = "gid://shopify/Order/{$orderNumber}";
                $debug['queries_tried'][] = ['query' => "id: {$gid}", 'type' => 'by_id'];

                // Different query for searching by ID
                // Note: We don't request customer data to avoid PII restrictions
                $idQuery = <<<'GRAPHQL'
                query FindOrderById($id: ID!) {
                  order(id: $id) {
                    id
                    name
                    createdAt
                    lineItems(first: 50) {
                      edges {
                        node {
                          id
                          title
                          quantity
                          sku
                          customAttributes {
                            key
                            value
                          }
                        }
                      }
                    }
                  }
                }
                GRAPHQL;

                try {
                    $idResponse = $this->executeGraphQLQuery($idQuery, ['id' => $gid]);
                    if (isset($idResponse['data']['order'])) {
                        $debug['queries_tried'][count($debug['queries_tried']) - 1]['response'] = 'found by ID';
                        // Format response to match the structure of the orders query
                        $response = [
                            'data' => [
                                'orders' => [
                                    'edges' => [
                                        ['node' => $idResponse['data']['order']]
                                    ]
                                ]
                            ]
                        ];
                    } else {
                        $debug['queries_tried'][count($debug['queries_tried']) - 1]['response'] = 'not found';
                    }
                } catch (Exception $e) {
                    // ID search failed, continue with empty response
                    $debug['queries_tried'][count($debug['queries_tried']) - 1]['error'] = $e->getMessage();
                    $this->logger->debug('Order ID search failed: ' . $e->getMessage());
                }
            }

            if (empty($response['data']['orders']['edges'])) {
                return ['order' => null, 'debug' => $debug];
            }

            $orderNode = $response['data']['orders']['edges'][0]['node'];

            // We don't extract customer info due to PII restrictions
            $customer = null;

            // Extract line items with custom attributes
            $lineItems = [];
            if (isset($orderNode['lineItems']['edges'])) {
                foreach ($orderNode['lineItems']['edges'] as $itemEdge) {
                    $itemNode = $itemEdge['node'];
                    $lineItem = [
                        'id' => $this->extractGid($itemNode['id']),
                        'title' => $itemNode['title'],
                        'quantity' => $itemNode['quantity'],
                        'sku' => $itemNode['sku'] ?? ''
                    ];

                    // Convert customAttributes to properties format
                    if (isset($itemNode['customAttributes']) && is_array($itemNode['customAttributes'])) {
                        $properties = [];
                        foreach ($itemNode['customAttributes'] as $attribute) {
                            if (isset($attribute['key']) && isset($attribute['value'])) {
                                $properties[] = [
                                    'name' => $attribute['key'],
                                    'value' => $attribute['value']
                                ];
                            }
                        }
                        $lineItem['properties'] = $properties;
                    }

                    $lineItems[] = $lineItem;
                }
            }

            $order = [
                'id' => $this->extractGid($orderNode['id']),
                'name' => $orderNode['name'],
                'created_at' => $orderNode['createdAt'] ?? '',
                'customer' => $customer,
                'line_items' => $lineItems
            ];

            return ['order' => $order, 'debug' => $debug];
        } catch (Exception $e) {
            $this->logger->error('Failed to find order by number: ' . $e->getMessage());
            $debug['final_error'] = $e->getMessage();
            return ['order' => null, 'debug' => $debug];
        }
    }

    public function findOrderByNumber(string $orderNumber): ?array
    {
        if (!$this->client) {
            $this->logger->error('Shopify client not initialized');
            return null;
        }

        try {
            // Remove # if present at the beginning
            $orderNumber = ltrim($orderNumber, '#');

            // GraphQL query to find order by name (order number)
            $graphqlQuery = <<<'GRAPHQL'
            query FindOrderByNumber($query: String!) {
              orders(first: 1, query: $query) {
                edges {
                  node {
                    id
                    name
                    createdAt
                    customer {
                      firstName
                      lastName
                      email
                    }
                    lineItems(first: 50) {
                      edges {
                        node {
                          id
                          title
                          quantity
                          sku
                          customAttributes {
                            key
                            value
                          }
                        }
                      }
                    }
                  }
                }
              }
            }
            GRAPHQL;

            // Try different search strategies

            // 1. Search by order name with # prefix (like #1001)
            $variables = ['query' => "name:#{$orderNumber}"];
            $response = $this->executeGraphQLQuery($graphqlQuery, $variables);

            // 2. If not found, try without the # prefix
            if (empty($response['data']['orders']['edges'])) {
                $variables = ['query' => "name:{$orderNumber}"];
                $response = $this->executeGraphQLQuery($graphqlQuery, $variables);
            }

            // 3. If still not found and the number is long (likely an ID), search by ID
            if (empty($response['data']['orders']['edges']) && strlen($orderNumber) > 8) {
                // For GraphQL, we need to use the full GID format
                $gid = "gid://shopify/Order/{$orderNumber}";

                // Different query for searching by ID
                $idQuery = <<<'GRAPHQL'
                query FindOrderById($id: ID!) {
                  order(id: $id) {
                    id
                    name
                    createdAt
                    customer {
                      firstName
                      lastName
                      email
                    }
                    lineItems(first: 50) {
                      edges {
                        node {
                          id
                          title
                          quantity
                          sku
                          customAttributes {
                            key
                            value
                          }
                        }
                      }
                    }
                  }
                }
                GRAPHQL;

                try {
                    $idResponse = $this->executeGraphQLQuery($idQuery, ['id' => $gid]);
                    if (isset($idResponse['data']['order'])) {
                        // Format response to match the structure of the orders query
                        $response = [
                            'data' => [
                                'orders' => [
                                    'edges' => [
                                        ['node' => $idResponse['data']['order']]
                                    ]
                                ]
                            ]
                        ];
                    }
                } catch (Exception $e) {
                    // ID search failed, continue with empty response
                    $this->logger->debug('Order ID search failed: ' . $e->getMessage());
                }
            }

            if (empty($response['data']['orders']['edges'])) {
                return null;
            }

            $orderNode = $response['data']['orders']['edges'][0]['node'];

            // Extract customer info
            $customer = null;
            if (isset($orderNode['customer'])) {
                $customer = [
                    'first_name' => $orderNode['customer']['firstName'] ?? '',
                    'last_name' => $orderNode['customer']['lastName'] ?? '',
                    'email' => $orderNode['customer']['email'] ?? ''
                ];
            }

            // Extract line items with custom attributes
            $lineItems = [];
            if (isset($orderNode['lineItems']['edges'])) {
                foreach ($orderNode['lineItems']['edges'] as $itemEdge) {
                    $itemNode = $itemEdge['node'];
                    $lineItem = [
                        'id' => $this->extractGid($itemNode['id']),
                        'title' => $itemNode['title'],
                        'quantity' => $itemNode['quantity'],
                        'sku' => $itemNode['sku'] ?? ''
                    ];

                    // Convert customAttributes to properties format
                    if (isset($itemNode['customAttributes']) && is_array($itemNode['customAttributes'])) {
                        $properties = [];
                        foreach ($itemNode['customAttributes'] as $attribute) {
                            if (isset($attribute['key']) && isset($attribute['value'])) {
                                $properties[] = [
                                    'name' => $attribute['key'],
                                    'value' => $attribute['value']
                                ];
                            }
                        }
                        $lineItem['properties'] = $properties;
                    }

                    $lineItems[] = $lineItem;
                }
            }

            return [
                'id' => $this->extractGid($orderNode['id']),
                'name' => $orderNode['name'],
                'created_at' => $orderNode['createdAt'] ?? '',
                'customer' => $customer,
                'line_items' => $lineItems
            ];
        } catch (Exception $e) {
            $this->logger->error('Failed to find order by number: ' . $e->getMessage());
            return null;
        }
    }

    public function findProductByQuery(string $query): ?array
    {
        if (!$this->client) {
            $this->logger->error('Shopify client not initialized');
            return null;
        }

        try {
            // First try to find by SKU
            $graphqlQuery = <<<'GRAPHQL'
            query FindProductBySku($query: String!) {
              products(first: 1, query: $query) {
                edges {
                  node {
                    id
                    title
                    handle
                    variants(first: 10) {
                      edges {
                        node {
                          id
                          sku
                          title
                        }
                      }
                    }
                    metafields(first: 50) {
                      edges {
                        node {
                          namespace
                          key
                          value
                        }
                      }
                    }
                  }
                }
              }
            }
            GRAPHQL;

            // Try searching by SKU first
            $variables = ['query' => "sku:{$query}"];
            $response = $this->executeGraphQLQuery($graphqlQuery, $variables);

            // If no product found by SKU, try searching by product ID
            if (empty($response['data']['products']['edges'])) {
                // Check if query is numeric (could be a product ID)
                if (is_numeric($query)) {
                    $variables = ['query' => "id:{$query}"];
                    $response = $this->executeGraphQLQuery($graphqlQuery, $variables);
                }
            }

            // If still no product found, try a general search
            if (empty($response['data']['products']['edges'])) {
                $variables = ['query' => $query];
                $response = $this->executeGraphQLQuery($graphqlQuery, $variables);
            }

            if (empty($response['data']['products']['edges'])) {
                return null;
            }

            $productNode = $response['data']['products']['edges'][0]['node'];

            // Extract variants
            $variants = [];
            if (isset($productNode['variants']['edges'])) {
                foreach ($productNode['variants']['edges'] as $variantEdge) {
                    $variantNode = $variantEdge['node'];
                    $variants[] = [
                        'id' => $this->extractGid($variantNode['id']),
                        'sku' => $variantNode['sku'] ?? '',
                        'title' => $variantNode['title'] ?? ''
                    ];
                }
            }

            // Extract metafields
            $metafields = [];
            if (isset($productNode['metafields']['edges'])) {
                foreach ($productNode['metafields']['edges'] as $metafieldEdge) {
                    $metafieldNode = $metafieldEdge['node'];
                    $key = $metafieldNode['namespace'] . '.' . $metafieldNode['key'];
                    $metafields[$key] = $metafieldNode['value'];
                }
            }

            return [
                'id' => $this->extractGid($productNode['id']),
                'title' => $productNode['title'],
                'handle' => $productNode['handle'] ?? '',
                'variants' => $variants,
                'metafields' => $metafields
            ];
        } catch (Exception $e) {
            $this->logger->error('Failed to find product by query: ' . $e->getMessage());
            return null;
        }
    }

    public function getProducts(int $limit = 50, ?string $cursor = null): array
    {
        if (!$this->client) {
            $this->logger->error('Shopify client not initialized');
            return [];
        }

        try {
            $query = <<<'GRAPHQL'
            query GetProducts($first: Int!, $after: String) {
              products(first: $first, after: $after) {
                pageInfo {
                  hasNextPage
                  endCursor
                }
                edges {
                  node {
                    id
                    title
                    descriptionHtml
                    handle
                    createdAt
                    updatedAt
                    vendor
                    productType
                    variants(first: 10) {
                      edges {
                        node {
                          id
                          title
                          price
                          sku
                          inventoryQuantity
                        }
                      }
                    }
                  }
                }
              }
            }
            GRAPHQL;

            $variables = [
                'first' => $limit
            ];

            if ($cursor) {
                $variables['after'] = $cursor;
            }

            $response = $this->executeGraphQLQuery($query, $variables);

            // Transform GraphQL response to a format compatible with our mapProductToEntity method
            $products = [];
            if (isset($response['data']['products']['edges']) && is_array($response['data']['products']['edges'])) {
                foreach ($response['data']['products']['edges'] as $edge) {
                    $node = $edge['node'];

                    // Extract variants
                    $variants = [];
                    if (isset($node['variants']['edges']) && is_array($node['variants']['edges'])) {
                        foreach ($node['variants']['edges'] as $variantEdge) {
                            $variantNode = $variantEdge['node'];
                            $variants[] = [
                                'id' => $this->extractGid($variantNode['id']),
                                'title' => $variantNode['title'],
                                'price' => $variantNode['price'],
                                'sku' => $variantNode['sku'] ?? '',
                                'inventory_quantity' => $variantNode['inventoryQuantity'] ?? 0
                            ];
                        }
                    }

                    // Map GraphQL product to REST-like structure for compatibility
                    $products[] = [
                        'id' => $this->extractGid($node['id']),
                        'title' => $node['title'],
                        'body_html' => $node['descriptionHtml'] ?? '',
                        'handle' => $node['handle'] ?? '',
                        'created_at' => $node['createdAt'] ?? '',
                        'updated_at' => $node['updatedAt'] ?? '',
                        'vendor' => $node['vendor'] ?? '',
                        'product_type' => $node['productType'] ?? '',
                        'variants' => $variants
                    ];
                }
            }

            return $products;
        } catch (Exception $e) {
            $this->logger->error('Failed to get products from Shopify: ' . $e->getMessage());
            return [];
        }
    }

    public function getOrders(
        int $limit = 50,
        ?string $cursor = null,
        string $status = 'any',
        bool $includeAll = false
    ): array {
        if (!$this->client) {
            $this->logger->error('Shopify client not initialized');
            return [];
        }

        try {
            // Build query filter based on status and exclude cancelled/archived by default
            $queryParts = [];

            if ($status !== 'any') {
                $queryParts[] = "status:" . strtoupper($status);
            }

            // Exclude cancelled and archived orders by default unless includeAll is true
            if (!$includeAll) {
                $queryParts[] = "NOT status:CANCELLED";
                $queryParts[] = "NOT status:ARCHIVED";
                $this->logger->info('Shopify order import: Excluding CANCELLED and ARCHIVED orders', [
                    'include_all' => $includeAll,
                    'status_filter' => $status
                ]);
            } else {
                $this->logger->info('Shopify order import: Including ALL orders (cancelled and archived)', [
                    'include_all' => $includeAll,
                    'status_filter' => $status
                ]);
            }

            $queryFilter = '';
            if (!empty($queryParts)) {
                $queryFilter = ', query: "' . implode(' AND ', $queryParts) . '"';
            }

            $query = <<<GRAPHQL
            query GetOrders(\$first: Int!, \$after: String) {
              orders(first: \$first, after: \$after{$queryFilter}) {
                pageInfo {
                  hasNextPage
                  endCursor
                }
                edges {
                  node {
                    id
                    name
                    createdAt
                    updatedAt
                    totalPrice
                    subtotalPrice
                    currencyCode
                    displayFinancialStatus
                    displayFulfillmentStatus
                    
                    lineItems(first: 50) {
                      edges {
                        node {
                          id
                          title
                          quantity
                          originalUnitPrice
                          sku
                          customAttributes {
                            key
                            value
                          }
                          variant {
                            id
                            product {
                              id
                            }
                          }
                        }
                      }
                    }
                  }
                }
              }
            }
            GRAPHQL;

            $variables = [
                'first' => $limit
            ];

            if ($cursor) {
                $variables['after'] = $cursor;
            }

            $response = $this->executeGraphQLQuery($query, $variables);

            // Transform GraphQL response to a format compatible with our mapOrderToEntity method
            $orders = [];
            if (isset($response['data']['orders']['edges']) && is_array($response['data']['orders']['edges'])) {
                foreach ($response['data']['orders']['edges'] as $edge) {
                    $node = $edge['node'];

                    // Extract line items
                    $lineItems = [];
                    if (isset($node['lineItems']['edges']) && is_array($node['lineItems']['edges'])) {
                        foreach ($node['lineItems']['edges'] as $itemEdge) {
                            $itemNode = $itemEdge['node'];
                            $lineItem = [
                                'id' => $this->extractGid($itemNode['id']),
                                'title' => $itemNode['title'],
                                'quantity' => $itemNode['quantity'],
                                'price' => $itemNode['originalUnitPrice'] ?? '0.00',
                                'sku' => $itemNode['sku'] ?? '',
                                'variant_id' => isset($itemNode['variant']['id']) ? $this->extractGid(
                                    $itemNode['variant']['id']
                                ) : null,
                                'product_id' => isset($itemNode['variant']['product']['id']) ? $this->extractGid(
                                    $itemNode['variant']['product']['id']
                                ) : null
                            ];

                            // Add custom attributes if available
                            if (isset($itemNode['customAttributes']) && is_array($itemNode['customAttributes'])) {
                                // Convert customAttributes to properties format for compatibility
                                $properties = [];
                                foreach ($itemNode['customAttributes'] as $attribute) {
                                    if (isset($attribute['key']) && isset($attribute['value'])) {
                                        $properties[] = [
                                            'name' => $attribute['key'],
                                            'value' => $attribute['value']
                                        ];
                                    }
                                }
                                $lineItem['properties'] = $properties;
                            }

                            $lineItems[] = $lineItem;
                        }
                    }

                    // Extract customer info
                    $customer = null;
                    if (isset($node['customer'])) {
                        $customer = [
                            'first_name' => $node['customer']['firstName'] ?? '',
                            'last_name' => $node['customer']['lastName'] ?? '',
                            'email' => $node['customer']['email'] ?? ''
                        ];
                    }

                    // Map GraphQL order to REST-like structure for compatibility
                    $orders[] = [
                        'id' => $this->extractGid($node['id']),
                        'name' => $node['name'] ?? '',
                        'created_at' => $node['createdAt'] ?? '',
                        'updated_at' => $node['updatedAt'] ?? '',
                        'total_price' => $node['totalPrice'] ?? '0.00',
                        'subtotal_price' => $node['subtotalPrice'] ?? '0.00',
                        'currency' => $node['currencyCode'] ?? 'EUR',
                        'financial_status' => $node['displayFinancialStatus'] ?? '',
                        'fulfillment_status' => $node['displayFulfillmentStatus'] ?? '',
                        'customer' => $customer,
                        'line_items' => $lineItems
                    ];
                }
            }

            return $orders;
        } catch (Exception $e) {
            $this->logger->error('Failed to get orders from Shopify: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Extract the numeric ID from a Shopify GraphQL Global ID (GID)
     * GraphQL IDs are in the format: gid://shopify/Resource/1234
     */
    private function extractGid(string $gid): string
    {
        $parts = explode('/', $gid);
        return end($parts);
    }

    public function mapProductToEntity(array $shopifyProduct): Product
    {
        $product = new Product();
        $product->setName($shopifyProduct['title']);

        // Set default values for required fields
        $product->setWidth(100);
        $product->setHeight(100);

        // Set product type to EXTERNAL
        $product->setProductType(ProductType::EXTERNAL);

        // Set empty elements array
        $product->setElements([]);

        // Create ProductChannel for Shopify
        $productChannel = new ProductChannel();
        $productChannel->setChannel('shopify');
        $productChannel->setExternalId((string)$shopifyProduct['id']);

        // Set external article number if available
        if (isset($shopifyProduct['handle'])) {
            $productChannel->setExternalArticleNumber($shopifyProduct['handle']);
        }

        $product->addProductChannel($productChannel);

        return $product;
    }

    public function mapOrderToEntity(array $shopifyOrder, ?User $user = null): Order
    {
        $order = new Order();
        $order->setOrderId($shopifyOrder['name'] ?? $shopifyOrder['id']);
        $order->setExternalReference($shopifyOrder['id']);
        $order->setChannel('shopify');
        $order->setChannelName('Shopify');

        // Set user if provided
        if ($user) {
            $order->setUser($user);
        }

        // Set default status to ToProcess
        $order->setStatus(OrderStatuses::ToProcess);

        // Extract customer information
        $firstName = '';
        $lastName = '';
        if (isset($shopifyOrder['customer']) && is_array($shopifyOrder['customer'])) {
            $customer = $shopifyOrder['customer'];
            $firstName = $customer['first_name'] ?? '';
            $lastName = $customer['last_name'] ?? '';
        }
        $order->setFirstname($firstName);
        $order->setLastname($lastName);

        // Set timestamps
        $now = new DateTime();
        $order->setCtime($now);
        $order->setMtime($now);

        // Create order positions for line items
        if (isset($shopifyOrder['line_items']) && is_array($shopifyOrder['line_items'])) {
            foreach ($shopifyOrder['line_items'] as $lineItem) {
                $quantity = $lineItem['quantity'] ?? 1;

                // Create multiple OrderPositions if quantity > 1
                for ($i = 0; $i < $quantity; $i++) {
                    $orderPosition = new OrderPosition();
                    $orderPosition->setOrderId($order);
                    // Set user ID from order
                    if ($order->getUser()) {
                        $orderPosition->setUserId($order->getUser());
                    }

                    // Set title with quantity indicator if more than 1
                    $title = $lineItem['title'] ?? 'Unknown Product';
                    if ($quantity > 1) {
                        $title .= ' (' . ($i + 1) . '/' . $quantity . ')';
                    }
                    $orderPosition->setTitle($title);
                    $orderPosition->setPrice((float)($lineItem['price'] ?? 0));
                    $orderPosition->setSku($lineItem['sku'] ?? '');
                    $orderPosition->setExternalReference($lineItem['id'] ?? '');

                    // Set product reference if available
                    if (!empty($lineItem['product_id'])) {
                        $orderPosition->setExternalProductId($lineItem['product_id']);

                        // Try to find the product in our database for this specific user
                        if ($order->getUser()) {
                            $product = null;

                            // 1. First try to find by Shopify channel and product ID
                            if (!empty($lineItem['product_id'])) {
                                $product = $this->productRepository->findByChannelAndExternalId(
                                    'shopify',
                                    $lineItem['product_id'],
                                    $order->getUser()
                                );
                            }

                            // 2. Fallback: try to find by SKU if available
                            if (!$product && !empty($lineItem['sku'])) {
                                $product = $this->productRepository->findBySku($lineItem['sku'], $order->getUser());
                            }

                            // 3. Fallback: try to find by any channel with this external ID
                            if (!$product && !empty($lineItem['product_id'])) {
                                $products = $this->productRepository->findBy([
                                    'user_id' => $order->getUser(),
                                    'product_type' => ProductType::EXTERNAL
                                ]);

                                foreach ($products as $candidateProduct) {
                                    foreach ($candidateProduct->getProductChannels() as $channel) {
                                        if ($channel->getExternalId() === $lineItem['product_id']) {
                                            $product = $candidateProduct;
                                            break 2;
                                        }
                                    }
                                }
                            }

                            if ($product) {
                                $orderPosition->setProductId($product);
                            } else {
                                // CRITICAL: If no product is found, throw exception to prevent order import
                                $this->logger->warning(
                                    'No matching product found for Shopify line item - skipping order',
                                    [
                                        'user_id' => $order->getUser()->getUuid(),
                                        'order_id' => $shopifyOrder['id'] ?? 'unknown',
                                        'line_item_id' => $lineItem['id'] ?? 'unknown',
                                        'product_id' => $lineItem['product_id'] ?? 'unknown',
                                        'sku' => $lineItem['sku'] ?? 'unknown',
                                        'title' => $lineItem['title'] ?? 'unknown'
                                    ]
                                );
                                throw new RuntimeException(
                                    'No matching product found for line item: ' . ($lineItem['title'] ?? 'unknown')
                                );
                            }
                        }
                    }

                    // Process line item properties for engraving details
                    if (!empty($lineItem['properties']) && is_array($lineItem['properties'])) {
                        // Get field mappings from API credentials
                        $credential = $this->apiCredentialRepository->findOneBy([
                            'user' => $order->getUser(),
                            'service' => 'shopify'
                        ]);

                        if ($credential) {
                            $params = $credential->getAdditionalParams();

                            // Seite 1
                            $gravurField = $params['gravur_field'] ?? 'Gravur';
                            $fontField = $params['font_field'] ?? null;
                            $iconField = $params['icon_field'] ?? null;
                            $svgCodeField = $params['svg_code_field'] ?? 'SVG Code';

                            // Arrays to store property values
                            $propertyValues = [];
                            foreach ($lineItem['properties'] as $property) {
                                if (isset($property['name']) && isset($property['value'])) {
                                    $propertyValues[$property['name']] = $property['value'];
                                }
                            }

                            // Get the product to use its elements as template
                            $product = $orderPosition->getProductId();
                            if ($product && !empty($product->getElements())) {
                                $productElements = $product->getElements();
                                $elements = [];

                                // Process each product element and personalize it
                                foreach ($productElements as $productElement) {
                                    // Start with a complete copy of the product element
                                    $personalizedElement = [
                                        'id' => $productElement['id'] ?? 'el_' . uniqid('', true) . '.' . random_int(
                                                10000000,
                                                99999999
                                            ),
                                        'type' => $productElement['type'] ?? 'text',
                                        'color' => $productElement['color'] ?? '00',
                                        'width' => $productElement['width'] ?? 0,
                                        'height' => $productElement['height'] ?? 0,
                                        'top' => $productElement['top'] ?? 0,
                                        'font_size' => $productElement['font_size'] ?? 12,
                                        'font' => $productElement['font'] ?? 'Go Noto Kurrent-Regular',
                                        'max_chars' => $productElement['max_chars'] ?? null,
                                        'text' => $productElement['text'] ?? '',
                                        'alignment' => $productElement['alignment'] ?? 'center',
                                        'border_distance' => $productElement['border_distance'] ?? 0,
                                        'side' => $productElement['side'] ?? 1
                                    ];

                                    // Add additional fields if they exist in the original element
                                    if (isset($productElement['image'])) {
                                        $personalizedElement['image'] = $productElement['image'];
                                    }
                                    if (isset($productElement['image_position'])) {
                                        $personalizedElement['image_position'] = $productElement['image_position'];
                                    }

                                    // Handle text personalization based on Shopify properties
                                    if ($productElement['type'] === 'text' || $productElement['type'] === 'text_with_image') {
                                        // Use the gravur field value as personalized text
                                        if (isset($propertyValues[$gravurField]) && !empty($propertyValues[$gravurField])) {
                                            $personalizedElement['text'] = $propertyValues[$gravurField];
                                        }

                                        // Set font if available
                                        if ($fontField && isset($propertyValues[$fontField]) && !empty($propertyValues[$fontField])) {
                                            $personalizedElement['font'] = $propertyValues[$fontField];
                                        }
                                    }

                                    // Handle SVG-Code personalization based on Shopify properties
                                    if ($productElement['type'] === 'image') {
                                        // Use the SVG code field value as personalized SVG
                                        if ($svgCodeField && isset($propertyValues[$svgCodeField]) && !empty($propertyValues[$svgCodeField])) {
                                            $personalizedElement['svgcode'] = $propertyValues[$svgCodeField];
                                        }
                                    }

                                    // Handle icon field
                                    if ($iconField && isset($propertyValues[$iconField]) && !empty($propertyValues[$iconField])) {
                                        $personalizedElement['icon'] = $propertyValues[$iconField];
                                    }

                                    $elements[] = $personalizedElement;
                                }

                                // Set the personalized elements
                                if (!empty($elements)) {
                                    $orderPosition->setElements($elements);

                                    // Count unique sides and set the sides field
                                    $uniqueSides = [];
                                    foreach ($elements as $element) {
                                        $side = $element['side'] ?? 1;
                                        $uniqueSides[$side] = true;
                                    }
                                    $orderPosition->setSides(count($uniqueSides) ?: 1);
                                }
                            } else {
                                // Fallback: Create simple element structure if no product elements
                                $mainText = isset($propertyValues[$gravurField]) ? $propertyValues[$gravurField] : '';
                                $font = ($fontField && isset($propertyValues[$fontField])) ? $propertyValues[$fontField] : 'Go Noto Kurrent-Regular';
                                $icon = ($iconField && isset($propertyValues[$iconField])) ? $propertyValues[$iconField] : '';

                                if (!empty($mainText)) {
                                    $elements = [
                                        [
                                            'id' => 'el_' . uniqid('', true) . '.' . random_int(10000000, 99999999),
                                            'type' => 'text',
                                            'color' => '00',
                                            'width' => 100,
                                            'height' => 20,
                                            'top' => 0,
                                            'font_size' => 12,
                                            'font' => $font,
                                            'max_chars' => null,
                                            'text' => $mainText,
                                            'alignment' => 'center',
                                            'border_distance' => 0,
                                            'side' => 1,
                                            'icon' => $icon
                                        ]
                                    ];

                                    $orderPosition->setElements($elements);
                                    $orderPosition->setSides(1);
                                }
                            }
                        }
                    }

                    // Generate UUID for the order position
                    $orderPosition->setUuid($this->uuidService->generateUuid());

                    // Set timestamps
                    $orderPosition->setCtime($now);
                    $orderPosition->setMtime($now);

                    // Add order position to order
                    $order->addOrderPosition($orderPosition);
                }
            }
        }

        return $order;
    }
}
