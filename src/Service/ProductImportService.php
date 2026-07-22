<?php

namespace App\Service;

use App\Config\ApiServices;
use App\Entity\ProductImportJob;
use App\Entity\User;
use App\Repository\ApiCredentialRepository;
use App\Service\ProductImport\AmazonProductImporter;
use App\Service\ProductImport\EtsyProductImporter;
use App\Service\ProductImport\ShopifyProductImporter;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

class ProductImportService
{
    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private ApiAccessService $apiAccessService,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private LoggerInterface $productImportLogger,
        private AmazonProductImporter $amazonImporter,
        private ShopifyProductImporter $shopifyImporter,
        private EtsyProductImporter $etsyImporter
    ) {
    }

    /**
     * Get available channels for a user based on their API credentials
     */
    public function getAvailableChannelsForUser(User $user): array
    {
        $availableChannels = [];
        $allServices = ApiServices::getAvailableServices();

        foreach ($allServices as $serviceKey => $serviceName) {
            // Check if user has access to this service
            if (!$this->apiAccessService->hasAccess($user, $serviceKey)) {
                continue;
            }

            // Check if user has credentials for this service
            $credential = $this->apiCredentialRepository->findByUserAndService($user, $serviceKey);
            if ($credential) {
                $availableChannels[$serviceKey] = $serviceName;
            }
        }

        return $availableChannels;
    }

    /**
     * Process a product import job
     */
    public function processImport(ProductImportJob $job): array
    {
        $user = $job->getUser();
        $channels = $job->getChannels();
        $totalImported = 0;
        $details = [];

        $this->productImportLogger->info('Product Import Job gestartet', [
            'jobId' => $job->getUuid(),
            'userId' => $user->getUuid(),
            'channels' => $channels,
            'userEmail' => $user->getEmailAddress()
        ]);

        foreach ($channels as $channel) {
            try {
                $this->productImportLogger->info('Channel Import gestartet', [
                    'jobId' => $job->getUuid(),
                    'channel' => $channel,
                    'userId' => $user->getUuid()
                ]);

                $channelResult = $this->importFromChannel($user, $channel, $job->getUuid());
                $totalImported += $channelResult['imported'];
                $details[$channel] = $channelResult;

                $this->productImportLogger->info('Channel Import abgeschlossen', [
                    'jobId' => $job->getUuid(),
                    'channel' => $channel,
                    'imported' => $channelResult['imported'],
                    'existing' => $channelResult['existing'],
                    'errors' => $channelResult['errors']
                ]);

            } catch (Exception $e) {
                $this->productImportLogger->error('Channel Import fehlgeschlagen', [
                    'jobId' => $job->getUuid(),
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);

                $details[$channel] = [
                    'imported' => 0,
                    'existing' => 0,
                    'errors' => 1,
                    'error_message' => $e->getMessage()
                ];
            }
        }

        $this->productImportLogger->info('Product Import Job abgeschlossen', [
            'jobId' => $job->getUuid(),
            'totalImported' => $totalImported,
            'channelDetails' => $details
        ]);

        return [
            'totalImported' => $totalImported,
            'details' => $details
        ];
    }

    /**
     * Import products from a specific channel using service-based importers
     */
    private function importFromChannel(User $user, string $channel, string $jobId): array
    {
        $this->productImportLogger->info('Service-basierter Import gestartet', [
            'jobId' => $jobId,
            'channel' => $channel,
            'userId' => $user->getUuid()
        ]);

        // Get the appropriate importer for the channel
        $importer = $this->getImporterForChannel($channel);
        if (!$importer) {
            $this->productImportLogger->error('Unsupported channel', [
                'jobId' => $jobId,
                'channel' => $channel,
                'userId' => $user->getUuid()
            ]);
            throw new InvalidArgumentException("Unsupported channel: $channel");
        }

        $this->productImportLogger->info('Importer gefunden, starte Import', [
            'jobId' => $jobId,
            'channel' => $channel,
            'importerClass' => get_class($importer)
        ]);

        // Execute the import using the service
        $result = $importer->importProducts($user, 100);

        $this->productImportLogger->info('Import-Service abgeschlossen', [
            'jobId' => $jobId,
            'channel' => $channel,
            'imported' => $result->getImported(),
            'existing' => $result->getExisting(),
            'errors' => count($result->getErrors()),
            'errorMessages' => $result->getErrors()
        ]);

        // Convert ImportResult to legacy array format for compatibility
        return [
            'imported' => $result->getImported(),
            'existing' => $result->getExisting(),
            'errors' => count($result->getErrors()),
            'error_message' => !empty($result->getErrors()) ? implode(', ', $result->getErrors()) : null,
            'message' => $result->getMessage(),
            'output' => $result->getMessage() ?? 'Service-basierter Import abgeschlossen'
        ];
    }

    /**
     * Get the appropriate importer service for a channel
     */
    private function getImporterForChannel(string $channel): ?object
    {
        return match ($channel) {
            ApiServices::AMAZON => $this->amazonImporter,
            ApiServices::SHOPIFY => $this->shopifyImporter,
            ApiServices::ETSY => $this->etsyImporter,
            default => null
        };
    }


    /**
     * Check if user has any running import jobs
     */
    public function hasRunningImportForUser(User $user): bool
    {
        return $this->entityManager->getRepository(ProductImportJob::class)
            ->hasRunningJobForUser($user);
    }

    /**
     * Get the latest import job for a user
     */
    public function getLatestImportForUser(User $user): ?ProductImportJob
    {
        return $this->entityManager->getRepository(ProductImportJob::class)
            ->findLatestForUser($user);
    }

    /**
     * Get import history for a user
     */
    public function getImportHistoryForUser(User $user, int $limit = 10): array
    {
        return $this->entityManager->getRepository(ProductImportJob::class)
            ->findHistoryForUser($user, $limit);
    }
}
