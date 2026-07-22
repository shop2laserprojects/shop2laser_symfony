<?php

namespace App\Service\ApiServices;

use App\Entity\ApiCredential;
use App\Entity\User;
use App\Repository\ApiCredentialRepository;
use DateTime;
use DateTimeInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AmazonApiService
{
    private const TOKEN_URL = 'https://api.amazon.com/auth/o2/token';
    // Regional API endpoints map
    private const API_ENDPOINTS = [
        'de' => 'https://sellingpartnerapi-eu.amazon.com',
        'uk' => 'https://sellingpartnerapi-eu.amazon.com',
        'fr' => 'https://sellingpartnerapi-eu.amazon.com',
        'it' => 'https://sellingpartnerapi-eu.amazon.com',
        'es' => 'https://sellingpartnerapi-eu.amazon.com',
        'us' => 'https://sellingpartnerapi-na.amazon.com'
    ];

    // Regional marketplace IDs
    private const MARKETPLACE_IDS = [
        'de' => 'A1PA6795UKMFR9',  // Germany
        'uk' => 'A1F83G8C2ARO7P',  // United Kingdom
        'fr' => 'A13V1IB3VIYZZH',  // France
        'it' => 'APJ6JRA9NG5V4',   // Italy
        'es' => 'A1RKKUPIHCS9HS',  // Spain
        'us' => 'ATVPDKIKX0DER'    // United States
    ];

    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private LoggerInterface $logger,
        private string $amazonClientId,
        private string $amazonClientSecret
    ) {
    }

    /**
     * Retrieves a user's Amazon credentials
     */
    public function getCredential(User $user): ?ApiCredential
    {
        return $this->apiCredentialRepository->findOneBy([
            'user' => $user,
            'service' => 'amazon'
        ]);
    }

    /**
     * Check if the access token is expired and refresh if needed
     */
    public function ensureValidToken(User $user): ?ApiCredential
    {
        $credential = $this->getCredential($user);

        if (!$credential) {
            $this->logger->warning('No Amazon credentials found for user: ' . $user->getEmail());
            return null;
        }

        $additionalParams = $credential->getAdditionalParams();

        // Check if token is expired or will expire in the next 5 minutes
        if (isset($additionalParams['expires_at']) && $additionalParams['expires_at'] < (time() + 300)) {
            $this->logger->info('Refreshing Amazon token for user: ' . $user->getEmail());

            if (!isset($additionalParams['refresh_token'])) {
                $this->logger->error('Missing refresh token for user: ' . $user->getEmail());
                return null;
            }

            try {
                $client = HttpClient::create();

                $response = $client->request('POST', self::TOKEN_URL, [
                    'headers' => [
                        'Content-Type' => 'application/x-www-form-urlencoded'
                    ],
                    'body' => [
                        'grant_type' => 'refresh_token',
                        'refresh_token' => $additionalParams['refresh_token'],
                        'client_id' => $this->amazonClientId,
                        'client_secret' => $this->amazonClientSecret
                    ]
                ]);

                $data = $response->toArray();

                // Update the access token
                $credential->setPassword($data['access_token']);

                // Update the expiration and token type
                $additionalParams['expires_in'] = $data['expires_in'];
                $additionalParams['token_type'] = $data['token_type'];
                $additionalParams['expires_at'] = time() + $data['expires_in'];

                // If a new refresh token is provided, update it
                if (isset($data['refresh_token'])) {
                    $additionalParams['refresh_token'] = $data['refresh_token'];
                }

                $credential->setAdditionalParams($additionalParams);
                $credential->setMtime(new DateTime());

                $this->apiCredentialRepository->save($credential, true);

                $this->logger->info('Successfully refreshed Amazon token for user: ' . $user->getEmail());
            } catch (Exception $e) {
                $this->logger->error('Failed to refresh Amazon token: ' . $e->getMessage());
                return null;
            }
        }

        return $credential;
    }

    /**
     * Creates an authenticated HTTP client for Amazon SP-API
     */
    private function createAuthenticatedClient(User $user): ?HttpClientInterface
    {
        $credential = $this->ensureValidToken($user);

        if (!$credential) {
            return null;
        }

        $accessToken = $credential->getPassword();

        return HttpClient::create([
            'headers' => [
                'Authorization' => 'Bearer ' . $accessToken,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ]
        ]);
    }

    /**
     * Get the API endpoint and marketplace ID for the user's region
     */
    private function getRegionSettings(User $user): array
    {
        $credential = $this->getCredential($user);

        if (!$credential) {
            return [
                'endpoint' => self::API_ENDPOINTS['de'],  // Default to Germany if no credentials
                'marketplaceId' => self::MARKETPLACE_IDS['de']
            ];
        }

        $additionalParams = $credential->getAdditionalParams();
        $region = $additionalParams['region'] ?? 'de';  // Default to Germany if no region is set

        return [
            'endpoint' => self::API_ENDPOINTS[$region] ?? self::API_ENDPOINTS['de'],
            'marketplaceId' => self::MARKETPLACE_IDS[$region] ?? self::MARKETPLACE_IDS['de']
        ];
    }

    /**
     * Get seller info
     */
    public function getSellerInfo(User $user): ?array
    {
        $client = $this->createAuthenticatedClient($user);

        if (!$client) {
            return null;
        }

        $regionSettings = $this->getRegionSettings($user);

        try {
            $response = $client->request('GET', $regionSettings['endpoint'] . '/sellers/v1/marketplaceParticipations');

            return $response->toArray();
        } catch (Exception $e) {
            $this->logger->error('Failed to fetch seller info: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get products for a seller
     */
    public function getProducts(User $user, ?DateTime $startDate = null, int $limit = 50): ?array
    {
        $client = $this->createAuthenticatedClient($user);

        if (!$client) {
            return null;
        }

        // If no start date is provided, use a default (e.g., 30 days ago)
        if (!$startDate) {
            $startDate = new DateTime();
            $startDate->modify('-30 days');
        }

        $regionSettings = $this->getRegionSettings($user);

        $queryParams = [
            'MarketplaceId' => $regionSettings['marketplaceId'],
            'CreatedAfter' => $startDate->format(DateTimeInterface::ISO8601),
            'MaxResultsPerPage' => $limit
        ];

        try {
            $response = $client->request('GET', $regionSettings['endpoint'] . '/catalog/v0/items', [
                'query' => $queryParams
            ]);

            return $response->toArray();
        } catch (Exception $e) {
            $this->logger->error('Failed to fetch products: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get orders for a seller
     */
    public function getOrders(User $user, ?DateTime $startDate = null, int $limit = 50): ?array
    {
        $client = $this->createAuthenticatedClient($user);

        if (!$client) {
            return null;
        }

        // If no start date is provided, use a default (e.g., 30 days ago)
        if (!$startDate) {
            $startDate = new DateTime();
            $startDate->modify('-30 days');
        }

        $regionSettings = $this->getRegionSettings($user);

        $queryParams = [
            'MarketplaceIds' => $regionSettings['marketplaceId'],
            'CreatedAfter' => $startDate->format(DateTimeInterface::ISO8601),
            'MaxResultsPerPage' => $limit
        ];

        try {
            $response = $client->request('GET', $regionSettings['endpoint'] . '/orders/v0/orders', [
                'query' => $queryParams
            ]);

            return $response->toArray();
        } catch (Exception $e) {
            $this->logger->error('Failed to fetch orders: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get order items for a specific order
     */
    public function getOrderItems(User $user, string $orderId): ?array
    {
        $client = $this->createAuthenticatedClient($user);

        if (!$client) {
            return null;
        }

        $regionSettings = $this->getRegionSettings($user);

        try {
            $response = $client->request(
                'GET',
                $regionSettings['endpoint'] . '/orders/v0/orders/' . $orderId . '/orderItems'
            );

            return $response->toArray();
        } catch (Exception $e) {
            $this->logger->error('Failed to fetch order items: ' . $e->getMessage());
            return null;
        }
    }
}
