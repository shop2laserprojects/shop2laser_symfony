<?php

namespace App\MessageHandler;

use App\Entity\OrderImportJob;
use App\Message\ProcessOrderImportMessage;
use App\Service\OrderImport\ShopifyOrderImporter;
use App\Service\OrderImport\EtsyOrderImporter;
use App\Service\OrderImport\AmazonOrderImporter;
use App\Service\ApiServices\ShopifyApiService;
use App\Service\ApiServices\EtsyApiService;
use App\Service\ApiAccessService;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class ProcessOrderImportMessageHandler
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private ShopifyOrderImporter $shopifyAdapter,
        private EtsyOrderImporter $etsyAdapter,
        private AmazonOrderImporter $amazonAdapter,
        private ShopifyApiService $shopifyApiService,
        private EtsyApiService $etsyApiService,
        private ApiAccessService $apiAccessService,
        private LoggerInterface $logger
    ) {
    }

    public function __invoke(ProcessOrderImportMessage $message): void
    {
        $jobUuid = $message->getJobUuid();
        $channel = $message->getChannel();
        $options = $message->getOptions();

        $this->logger->info('Processing order import', [
            'job_uuid' => $jobUuid,
            'channel' => $channel,
            'options' => $options
        ]);

        // Get the import job
        $job = $this->entityManager->getRepository(OrderImportJob::class)->find($jobUuid);
        if (!$job) {
            $this->logger->error('Order import job not found', ['job_uuid' => $jobUuid]);
            return;
        }

        $user = $job->getUser();
        if (!$user) {
            $this->logger->error('User not found for order import job', ['job_uuid' => $jobUuid]);
            return;
        }

        try {
            // Mark job as started
            $job->setStatus(OrderImportJob::STATUS_PROCESSING);
            $job->setStartedAt(new \DateTimeImmutable());
            $this->entityManager->flush();

            // Check if user has access to this channel
            if (!$this->apiAccessService->hasAccess($user, $channel)) {
                $reason = $this->apiAccessService->getAccessDeniedReason($user, $channel);
                throw new \Exception("User does not have access to $channel service. Reason: $reason");
            }

            $orders = [];
            $adapter = null;

            // Get orders from the appropriate API
            switch ($channel) {
                case 'shopify':
                    if (!$this->shopifyApiService->initializeForUser($user->getUuid())) {
                        throw new \Exception('Failed to initialize Shopify API');
                    }
                    if (!$this->shopifyApiService->testConnection()) {
                        throw new \Exception('Shopify API connection test failed');
                    }
                    $orders = $this->shopifyApiService->getOrders(
                        $options['limit'] ?? 50,
                        null,
                        $options['status'] ?? 'any',
                        $options['include_all'] ?? false
                    );
                    $adapter = $this->shopifyAdapter;
                    break;

                case 'etsy':
                    if (!$this->etsyApiService->initializeForUser($user)) {
                        throw new \Exception('Failed to initialize Etsy API');
                    }
                    $orders = $this->etsyApiService->getOrders(
                        $options['limit'] ?? 50,
                        $options['status'] ?? 'any'
                    );
                    $adapter = $this->etsyAdapter;
                    break;

                case 'amazon':
                    // Amazon would need similar implementation
                    $adapter = $this->amazonAdapter;
                    throw new \Exception('Amazon order import not yet implemented');
                    break;

                default:
                    throw new \Exception("Unsupported channel: $channel");
            }

            if (empty($orders)) {
                $this->logger->info('No orders found for import', [
                    'job_uuid' => $jobUuid,
                    'channel' => $channel,
                    'user_id' => $user->getUuid()
                ]);

                // Mark job as completed with no orders
                $job->setStatus(OrderImportJob::STATUS_COMPLETED);
                $job->setCompletedAt(new \DateTimeImmutable());
                $job->setImportStats([
                    'total_processed' => 0,
                    'orders_imported' => 0,
                    'orders_updated' => 0,
                    'orders_skipped' => 0,
                    'errors' => 0,
                    'positions_created' => 0
                ]);
                $this->entityManager->flush();
                return;
            }

            // Limit to max orders if specified
            if (isset($options['max_orders']) && count($orders) > $options['max_orders']) {
                $orders = array_slice($orders, 0, $options['max_orders']);
            }

            // Import orders using the appropriate adapter with existing job
            $options['existing_job'] = $job;
            $result = $adapter->importOrders($orders, $user, $options);

            // Update job status
            if ($result->hasErrors()) {
                $job->setStatus(OrderImportJob::STATUS_COMPLETED_WITH_ERRORS);
                $job->setErrorMessage('Some orders could not be imported. Check logs for details.');
            } else {
                $job->setStatus(OrderImportJob::STATUS_COMPLETED);
            }

            $job->setCompletedAt(new \DateTimeImmutable());
            $job->setImportStats([
                'total_processed' => $result->getTotalProcessed(),
                'orders_imported' => $result->getImportedCount(),
                'orders_updated' => $result->getUpdatedCount(),
                'orders_skipped' => $result->getSkippedCount(),
                'errors' => $result->getErrorCount(),
                'positions_created' => $result->getPositionCount()
            ]);

            $this->entityManager->flush();

            $this->logger->info('Order import completed successfully', [
                'job_uuid' => $jobUuid,
                'channel' => $channel,
                'user_id' => $user->getUuid(),
                'stats' => $job->getImportStats()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Order import failed', [
                'job_uuid' => $jobUuid,
                'channel' => $channel,
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Mark job as failed
            $job->setStatus(OrderImportJob::STATUS_FAILED);
            $job->setCompletedAt(new \DateTimeImmutable());
            $job->setErrorMessage($e->getMessage());
            $this->entityManager->flush();

            // Re-throw to ensure message is marked as failed
            throw $e;
        }
    }
}
