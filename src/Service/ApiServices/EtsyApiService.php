<?php

namespace App\Service\ApiServices;

use App\Config\ApiServices;
use App\Entity\ApiCredential;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Repository\ApiCredentialRepository;
use App\Repository\ProductRepository;
use App\Service\EncryptionService;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class EtsyApiService
{
    private const ETSY_API_BASE_URL = 'https://api.etsy.com/v3';
    private const ETSY_TOKEN_URL = 'https://api.etsy.com/v3/public/oauth/token';

    private ?ApiCredential $credential = null;
    private ?HttpClientInterface $client = null;

    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private EntityManagerInterface $entityManager,
        private UuidService $uuidService,
        private LoggerInterface $logger,
        private string $etsyClientId,
    ) {
    }

    /**
     * Initialize API credentials for a specific user (alternative method name)
     */
    public function initializeForUser(User $user): bool
    {
        return $this->initForUser($user);
    }

    /**
     * Initialize API credentials for a specific user
     */
    public function initForUser(User $user): bool
    {
        $this->credential = $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => ApiServices::ETSY
        ]);

        if (!$this->credential) {
            $this->logger->error('No Etsy credentials found for user', [
                'user_uuid' => $user->getUuid()
            ]);
            return false;
        }

        // Check if token is expired and needs refresh
        $additionalParams = $this->credential->getAdditionalParams();
        if (isset($additionalParams['expires_at']) && $additionalParams['expires_at'] < time()) {
            $this->refreshToken();
        }

        $this->client = HttpClient::create();

        return true;
    }

    /**
     * Refresh the OAuth access token
     */
    public function refreshToken(): bool
    {
        if (!$this->credential) {
            $this->logger->error('Cannot refresh token: No credentials initialized');
            return false;
        }

        $additionalParams = $this->credential->getAdditionalParams();

        if (!isset($additionalParams['refresh_token'])) {
            $this->logger->error('Cannot refresh token: No refresh token available');
            return false;
        }

        try {
            $client = HttpClient::create();

            $response = $client->request('POST', self::ETSY_TOKEN_URL, [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded'
                ],
                'body' => [
                    'grant_type' => 'refresh_token',
                    'client_id' => $this->etsyClientId,
                    'refresh_token' => $additionalParams['refresh_token']
                ]
            ]);

            $data = $response->toArray();

            // Update the stored tokens
            $this->credential->setPassword($data['access_token']);

            $newParams = [
                'refresh_token' => $data['refresh_token'],
                'expires_in' => $data['expires_in'],
                'token_type' => $data['token_type'],
                'expires_at' => time() + $data['expires_in']
            ];

            $this->credential->setAdditionalParams($newParams);
            $this->credential->setMtime(new DateTime());

            $this->entityManager->persist($this->credential);
            $this->entityManager->flush();

            return true;
        } catch (Exception $e) {
            $this->logger->error('Failed to refresh Etsy token', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Make an authenticated request to the Etsy API
     */
    private function makeRequest(string $method, string $endpoint, array $options = []): array
    {
        if (!$this->client || !$this->credential) {
            throw new RuntimeException('Etsy API service not initialized with credentials');
        }

        $accessToken = $this->credential->getPassword();

        $defaultOptions = [
            'headers' => [
                'Authorization' => 'Bearer ' . $accessToken,
                'x-api-key' => $this->etsyClientId,
                'Accept' => 'application/json'
            ]
        ];

        $mergedOptions = array_merge_recursive($defaultOptions, $options);

        try {
            $response = $this->client->request(
                $method,
                self::ETSY_API_BASE_URL . $endpoint,
                $mergedOptions
            );

            return $response->toArray();
        } catch (Exception $e) {
            $this->logger->error('Etsy API request failed', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage()
            ]);

            throw $e;
        }
    }

    /**
     * Get information about the user's Etsy shop
     */
    public function getShopInfo(): ?array
    {
        try {
            $response = $this->makeRequest('GET', '/application/users/me/shops');

            if (isset($response['results']) && count($response['results']) > 0) {
                // Store shop ID in additional params
                $shopData = $response['results'][0];
                $additionalParams = $this->credential->getAdditionalParams();
                $additionalParams['shop_id'] = $shopData['shop_id'];
                $additionalParams['shop_name'] = $shopData['shop_name'];

                $this->credential->setAdditionalParams($additionalParams);
                $this->entityManager->persist($this->credential);
                $this->entityManager->flush();

                return $shopData;
            }

            return null;
        } catch (Exception $e) {
            $this->logger->error('Failed to get Etsy shop info', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Get the shop ID from the credentials
     */
    public function getShopId(): ?string
    {
        if (!$this->credential) {
            return null;
        }

        $additionalParams = $this->credential->getAdditionalParams();

        if (isset($additionalParams['shop_id'])) {
            return $additionalParams['shop_id'];
        }

        // Try to fetch shop info if shop_id not found
        $shopInfo = $this->getShopInfo();
        if ($shopInfo) {
            return $shopInfo['shop_id'];
        }

        return null;
    }

    /**
     * Get active listings (products) from Etsy
     */
    public function getActiveListings(int $limit = 50, int $offset = 0): ?array
    {
        $shopId = $this->getShopId();
        if (!$shopId) {
            $this->logger->error('Cannot get listings: No shop ID available');
            return null;
        }

        try {
            $response = $this->makeRequest('GET', "/application/shops/{$shopId}/listings/active", [
                'query' => [
                    'limit' => $limit,
                    'offset' => $offset,
                    'includes' => 'images'
                ]
            ]);

            return $response['results'] ?? null;
        } catch (Exception $e) {
            $this->logger->error('Failed to get Etsy listings', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Get orders (receipts) from Etsy
     */
    public function getOrders(int $limit = 50, int $offset = 0): ?array
    {
        $shopId = $this->getShopId();
        if (!$shopId) {
            $this->logger->error('Cannot get orders: No shop ID available');
            return null;
        }

        try {
            $response = $this->makeRequest('GET', "/application/shops/{$shopId}/receipts", [
                'query' => [
                    'limit' => $limit,
                    'offset' => $offset,
                    'includes' => 'transactions'
                ]
            ]);

            return $response['results'] ?? null;
        } catch (Exception $e) {
            $this->logger->error('Failed to get Etsy orders', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Import products from Etsy into the local database
     */
    public function importProducts(User $user): array
    {
        $result = [
            'success' => 0,
            'failed' => 0,
            'total' => 0
        ];

        if (!$this->initForUser($user)) {
            return $result;
        }

        $offset = 0;
        $limit = 50;
        $hasMore = true;

        $productRepository = $this->entityManager->getRepository(Product::class);

        while ($hasMore) {
            $listings = $this->getActiveListings($limit, $offset);

            if (!$listings) {
                break;
            }

            $result['total'] += count($listings);

            foreach ($listings as $listing) {
                try {
                    // Check if product already exists
                    $existingProduct = $productRepository->findOneBy([
                        'user' => $user,
                        'externalId' => (string)$listing['listing_id'],
                        'source' => ApiServices::ETSY
                    ]);

                    if (!$existingProduct) {
                        $product = new Product();
                        $product->setUuid($this->uuidService->generateUuid());
                        $product->setUser($user);
                        $product->setSource(ApiServices::ETSY);
                        // Create ProductChannel for Etsy
                        $productChannel = new ProductChannel();
                        $productChannel->setChannel('etsy');
                        $productChannel->setExternalId((string)$listing['listing_id']);
                        $product->addProductChannel($productChannel);

                        $product->setCtime(new DateTime());
                    } else {
                        $product = $existingProduct;
                    }

                    $product->setName($listing['title']);
                    $product->setSku($listing['sku'] ?? ('ETSY-' . $listing['listing_id']));
                    $product->setDescription($listing['description'] ?? '');
                    $product->setPrice($listing['price']['amount'] / $listing['price']['divisor']);
                    $product->setActive(true);
                    $product->setMtime(new DateTime());

                    // Store additional data
                    $product->setAdditionalData([
                        'url' => $listing['url'],
                        'tags' => $listing['tags'] ?? [],
                        'images' => $listing['images'] ?? []
                    ]);

                    $this->entityManager->persist($product);
                    $result['success']++;
                } catch (Exception $e) {
                    $this->logger->error('Failed to import Etsy product', [
                        'listing_id' => $listing['listing_id'] ?? 'unknown',
                        'error' => $e->getMessage()
                    ]);

                    $result['failed']++;
                }
            }

            // Check if there are more listings to fetch
            if (count($listings) < $limit) {
                $hasMore = false;
            } else {
                $offset += $limit;
            }

            // Flush after each batch
            $this->entityManager->flush();
        }

        return $result;
    }

    /**
     * Import orders from Etsy into the local database
     */
    public function importOrders(User $user): array
    {
        $result = [
            'success' => 0,
            'failed' => 0,
            'total' => 0
        ];

        if (!$this->initForUser($user)) {
            return $result;
        }

        $offset = 0;
        $limit = 50;
        $hasMore = true;

        $orderRepository = $this->entityManager->getRepository(Order::class);
        $productRepository = $this->entityManager->getRepository(Product::class);

        while ($hasMore) {
            $receipts = $this->getOrders($limit, $offset);

            if (!$receipts) {
                break;
            }

            $result['total'] += count($receipts);

            foreach ($receipts as $receipt) {
                try {
                    // Check if order already exists
                    $existingOrder = $orderRepository->findOneBy([
                        'user' => $user,
                        'externalId' => (string)$receipt['receipt_id'],
                        'source' => ApiServices::ETSY
                    ]);

                    if (!$existingOrder) {
                        $order = new Order();
                        $order->setUuid($this->uuidService->generateUuid());
                        $order->setUser($user);
                        $order->setSource(ApiServices::ETSY);
                        $order->setExternalId((string)$receipt['receipt_id']);
                        $order->setCtime(new DateTime());
                    } else {
                        $order = $existingOrder;
                    }

                    // Set order data
                    $order->setOrderNumber('ETSY-' . $receipt['receipt_id']);
                    $order->setOrderDate(new DateTime($receipt['created_timestamp']));
                    $order->setStatus($receipt['status']);
                    $order->setTotalAmount($receipt['grandtotal']['amount'] / $receipt['grandtotal']['divisor']);
                    $order->setMtime(new DateTime());

                    // Set customer information
                    $buyerName = trim($receipt['name'] ?? '');
                    if (empty($buyerName)) {
                        $buyerName = $receipt['buyer_email'] ?? 'Unknown Customer';
                    }

                    $order->setCustomerName($buyerName);
                    $order->setCustomerEmail($receipt['buyer_email'] ?? '');

                    // Store additional data
                    $order->setAdditionalData([
                        'message_from_buyer' => $receipt['message_from_buyer'] ?? '',
                        'gift_message' => $receipt['gift_message'] ?? '',
                        'is_gift' => $receipt['is_gift'] ?? false,
                        'transactions' => $receipt['transactions'] ?? []
                    ]);

                    $this->entityManager->persist($order);

                    // Process order items (transactions)
                    if (isset($receipt['transactions']) && is_array($receipt['transactions'])) {
                        $this->processTransactions($order, $receipt['transactions'], $productRepository, $user);
                    }

                    $result['success']++;
                } catch (Exception $e) {
                    $this->logger->error('Failed to import Etsy order', [
                        'receipt_id' => $receipt['receipt_id'] ?? 'unknown',
                        'error' => $e->getMessage()
                    ]);

                    $result['failed']++;
                }
            }

            // Check if there are more orders to fetch
            if (count($receipts) < $limit) {
                $hasMore = false;
            } else {
                $offset += $limit;
            }

            // Flush after each batch
            $this->entityManager->flush();
        }

        return $result;
    }

    /**
     * Process transactions for an order
     */
    private function processTransactions(
        Order $order,
        array $transactions,
        ProductRepository $productRepository,
        User $user
    ): void {
        foreach ($transactions as $transaction) {
            // Find associated product using the new ProductChannel structure
            $product = $productRepository->findByChannelAndExternalId(
                'etsy',
                (string)$transaction['listing_id'],
                $user
            );

            if (!$product) {
                // CRITICAL: If no product is found, throw exception to prevent order import
                $this->logger->warning('No matching product found for Etsy transaction - skipping order', [
                    'user_id' => $user->getUuid(),
                    'order_id' => $order->getExternalId(),
                    'transaction_id' => $transaction['transaction_id'] ?? 'unknown',
                    'listing_id' => $transaction['listing_id'] ?? 'unknown',
                    'title' => $transaction['title'] ?? 'unknown'
                ]);
                throw new RuntimeException(
                    'No matching product found for transaction: ' . ($transaction['title'] ?? 'unknown')
                );
            }

            // Create order position only if product is found
            // This would depend on your actual OrderPosition entity structure
            // $orderPosition = new OrderPosition();
            // $orderPosition->setOrder($order);
            // $orderPosition->setProduct($product);
            // $orderPosition->setQuantity($transaction['quantity']);
            // etc...

            // $this->entityManager->persist($orderPosition);
        }
    }
}
