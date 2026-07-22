<?php

namespace App\Service;

use App\Config\OrderStatuses;
use App\Entity\Order;
use App\Entity\OrderImportJob;
use App\Entity\OrderPosition;
use App\Entity\User;
use App\Repository\ProductRepository;
use App\Repository\OrderRepository;
use App\Repository\OrderImportJobRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use DateTime;

class OrderImportService
{
    private EntityManagerInterface $entityManager;
    private ProductRepository $productRepository;
    private OrderRepository $orderRepository;
    private OrderImportJobRepository $jobRepository;
    private UuidService $uuidService;
    private LoggerInterface $logger;
    private ValidatorInterface $validator;

    public function __construct(
        EntityManagerInterface $entityManager,
        ProductRepository $productRepository,
        OrderRepository $orderRepository,
        OrderImportJobRepository $jobRepository,
        UuidService $uuidService,
        LoggerInterface $logger,
        ValidatorInterface $validator
    ) {
        $this->entityManager = $entityManager;
        $this->productRepository = $productRepository;
        $this->orderRepository = $orderRepository;
        $this->jobRepository = $jobRepository;
        $this->uuidService = $uuidService;
        $this->logger = $logger;
        $this->validator = $validator;
    }

    /**
     * Import orders from JSON data
     */
    public function importFromJson(
        array $data,
        User $user,
        string $source = 'api',
        array $options = []
    ): OrderImportResult {
        $this->logger->info('Starting JSON order import', [
            'user_id' => $user->getUuid(),
            'source' => $source,
            'order_count' => count($data['orders'] ?? [])
        ]);

        $this->logger->info('TRACE: importFromJson method started', [
            'user_id' => $user->getUuid(),
            'source' => $source
        ]);

        $this->logger->info('TRACE: About to validate JSON structure', [
            'user_id' => $user->getUuid()
        ]);

        // Validate JSON structure
        $validationResult = $this->validateJsonStructure($data);
        if (!$validationResult->isValid()) {
            $this->logger->info('TRACE: JSON validation failed', [
                'user_id' => $user->getUuid(),
                'errors' => $validationResult->getErrors()
            ]);

            // Update job status for validation failures
            if (isset($options['existing_job']) && $options['existing_job'] instanceof OrderImportJob) {
                $job = $options['existing_job'];
                $job->setStatus(OrderImportJob::STATUS_FAILED);
                $job->setCompletedAt(new DateTime());
                $job->setErrorMessage('JSON validation failed:' . "\n" . implode("\n", $validationResult->getErrors()));

                // Set job stats with error details
                $errorDetails = [];
                foreach ($validationResult->getErrors() as $index => $error) {
                    $errorDetails[] = [
                        'row' => $index + 1,
                        'message' => $error,
                        'order_number' => null,
                        'sku' => null
                    ];
                }

                $job->setImportStats([
                    'source' => 'json_import',
                    'total_orders' => count($data['orders'] ?? []),
                    'orders_processed' => 0,
                    'orders_imported' => 0,
                    'orders_updated' => 0,
                    'orders_skipped' => 0,
                    'positions_created' => 0,
                    'errors' => count($validationResult->getErrors()),
                    'error_details' => $errorDetails
                ]);

                $this->entityManager->flush();

                $this->logger->info('TRACE: Job status set to FAILED due to validation errors', [
                    'user_id' => $user->getUuid(),
                    'job_id' => $job->getUuid()
                ]);

                return new OrderImportResult($job, $validationResult->getErrors());
            }

            return new OrderImportResult(null, $validationResult->getErrors());
        }

        $this->logger->info('TRACE: JSON validation passed', [
            'user_id' => $user->getUuid()
        ]);

        // Use existing job or create new one
        if (isset($options['existing_job']) && $options['existing_job'] instanceof OrderImportJob) {
            $job = $options['existing_job'];
        } else {
            $job = $this->createImportJob($user, $source, count($data['orders'] ?? []));
        }

        try {
            $result = new OrderImportResult($job);

            // Process orders in batches
            $batchSize = $options['batch_size'] ?? 10;
            $orders = $data['orders'] ?? [];

            $totalBatches = ceil(count($orders) / $batchSize);
            $this->logger->info('TRACE: Starting batch processing', [
                'user_id' => $user->getUuid(),
                'total_orders' => count($orders),
                'batch_size' => $batchSize,
                'total_batches' => $totalBatches,
                'job_id' => $job->getUuid()
            ]);

            // Importer-Quelle in Options injizieren (für Order::setImporter)
            if (!isset($options['importer'])) {
                $options['importer'] = $source;
            }

            for ($i = 0; $i < count($orders); $i += $batchSize) {
                $batchNumber = intval($i / $batchSize) + 1;
                $this->logger->info('TRACE: Processing batch', [
                    'user_id' => $user->getUuid(),
                    'batch_number' => $batchNumber,
                    'total_batches' => $totalBatches,
                    'job_id' => $job->getUuid()
                ]);

                $batch = array_slice($orders, $i, $batchSize);
                $this->processBatch($batch, $user, $result, $options);

                $this->logger->info('TRACE: Batch processed, flushing', [
                    'user_id' => $user->getUuid(),
                    'batch_number' => $batchNumber,
                    'job_id' => $job->getUuid()
                ]);

                // Flush every batch to avoid memory issues
                $this->entityManager->flush();
                // Note: Removed entityManager->clear() to avoid detached entity issues
                // This may use more memory but ensures job status updates work correctly

                $this->logger->info('TRACE: Batch flushed successfully', [
                    'user_id' => $user->getUuid(),
                    'batch_number' => $batchNumber,
                    'job_id' => $job->getUuid()
                ]);
            }

            $this->logger->info('TRACE: All batches processed, completing job', [
                'user_id' => $user->getUuid(),
                'job_id' => $job->getUuid(),
                'imported' => $result->getImportedCount(),
                'updated' => $result->getUpdatedCount(),
                'errors' => $result->getErrorCount()
            ]);

            // Complete the job - fetch fresh reference after clear operations  
            $freshJob = $this->entityManager->find(OrderImportJob::class, $job->getUuid());
            if ($freshJob) {
                $this->logger->info('TRACE: Found fresh job reference, updating status', [
                    'user_id' => $user->getUuid(),
                    'job_id' => $job->getUuid(),
                    'current_status' => $freshJob->getStatus()
                ]);

                // Set status based on whether there were errors
                if ($result->getErrorCount() > 0 && $result->getImportedCount() == 0 && $result->getUpdatedCount(
                    ) == 0) {
                    $freshJob->setStatus(OrderImportJob::STATUS_FAILED);
                    $this->logger->info('TRACE: Setting job status to FAILED', [
                        'user_id' => $user->getUuid(),
                        'job_id' => $job->getUuid()
                    ]);
                } else {
                    $freshJob->setStatus(OrderImportJob::STATUS_COMPLETED);
                    $this->logger->info('TRACE: Setting job status to COMPLETED', [
                        'user_id' => $user->getUuid(),
                        'job_id' => $job->getUuid()
                    ]);
                }
                $freshJob->setCompletedAt(new DateTime());
                $freshJob->setImportStats($result->getStats());

                $this->logger->info('TRACE: About to flush job status update', [
                    'user_id' => $user->getUuid(),
                    'job_id' => $job->getUuid(),
                    'new_status' => $freshJob->getStatus()
                ]);

                $this->entityManager->flush();

                $this->logger->info('TRACE: Job status update flushed successfully', [
                    'user_id' => $user->getUuid(),
                    'job_id' => $job->getUuid(),
                    'final_status' => $freshJob->getStatus()
                ]);
            } else {
                $this->logger->error('TRACE: Could not find fresh job reference!', [
                    'user_id' => $user->getUuid(),
                    'job_id' => $job->getUuid()
                ]);
            }

            $this->logger->info('JSON order import completed', [
                'user_id' => $user->getUuid(),
                'imported' => $result->getImportedCount(),
                'updated' => $result->getUpdatedCount(),
                'errors' => $result->getErrorCount()
            ]);

            return $result;
        } catch (\Exception $e) {
            // Fetch fresh job reference in case of error after clear operations
            $freshJob = $this->entityManager->find(OrderImportJob::class, $job->getUuid());
            if ($freshJob) {
                $freshJob->setStatus(OrderImportJob::STATUS_FAILED);
                $freshJob->setCompletedAt(new DateTime());
                $freshJob->setErrorMessage($e->getMessage());
                $this->entityManager->flush();
            }

            $this->logger->error('JSON order import failed', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage()
            ]);

            throw $e;
        }
    }

    /**
     * Import a single order from JSON data
     */
    public function importSingleOrder(array $orderData, User $user, array $options = []): OrderImportResult
    {
        $result = new OrderImportResult();

        try {
            $this->processSingleOrder($orderData, $user, $result, $options);
            $this->entityManager->flush();

            return $result;
        } catch (\Exception $e) {
            $result->addError('order_processing_failed', $e->getMessage());
            $this->logger->error('Single order import failed', [
                'user_id' => $user->getUuid(),
                'order_data' => $orderData,
                'error' => $e->getMessage()
            ]);

            return $result;
        }
    }

    private function validateJsonStructure(array $data): ValidationResult
    {
        $errors = [];

        // Check if 'orders' key exists and is array
        if (!isset($data['orders']) || !is_array($data['orders'])) {
            $errors[] = "Root level must contain 'orders' array";
            return new ValidationResult(false, $errors);
        }

        // Validate each order
        foreach ($data['orders'] as $index => $order) {
            $orderErrors = $this->validateOrderStructure($order, $index);
            $errors = array_merge($errors, $orderErrors);
        }

        return new ValidationResult(empty($errors), $errors);
    }

    private function validateOrderStructure(array $order, int $index): array
    {
        $errors = [];
        $orderPrefix = "Order #{$index}: ";

        // Required fields - channel is now optional, defaults to 'json_import'
        $requiredFields = ['order_number'];
        foreach ($requiredFields as $field) {
            if (!isset($order[$field]) || empty(trim($order[$field]))) {
                $errors[] = $orderPrefix . "Missing required field: {$field}";
            }
        }

        // Validate status if provided
        if (isset($order['status'])) {
            try {
                OrderStatuses::from($order['status']);
            } catch (\ValueError $e) {
                $errors[] = $orderPrefix . "Invalid status: {$order['status']}";
            }
        }

        // Validate positions
        if (isset($order['positions'])) {
            if (!is_array($order['positions'])) {
                $errors[] = $orderPrefix . "Positions must be an array";
            } else {
                foreach ($order['positions'] as $posIndex => $position) {
                    $posErrors = $this->validatePositionStructure($position, $index, $posIndex);
                    $errors = array_merge($errors, $posErrors);
                }
            }
        }

        return $errors;
    }

    private function validatePositionStructure(array $position, int $orderIndex, int $posIndex): array
    {
        $errors = [];
        $posPrefix = "Order #{$orderIndex}, Position #{$posIndex}: ";

        // At least one product identification method must be provided
        $hasSku = isset($position['sku']) && !empty(trim($position['sku']));
        $hasChannelAndId = isset($position['channel']) && !empty(trim($position['channel']))
            && isset($position['external_product_id']) && !empty(trim($position['external_product_id']));

        if (!$hasSku && !$hasChannelAndId) {
            $errors[] = $posPrefix . "Must provide either 'sku' OR ('channel' + 'external_product_id') for product identification";
        }

        // Validate elements if provided
        if (isset($position['elements'])) {
            if (!is_array($position['elements'])) {
                $errors[] = $posPrefix . "Elements must be an array";
            } else {
                foreach ($position['elements'] as $elemIndex => $element) {
                    $elemErrors = $this->validateElementStructure($element, $orderIndex, $posIndex, $elemIndex);
                    $errors = array_merge($errors, $elemErrors);
                }
            }
        }

        return $errors;
    }

    private function validateElementStructure(array $element, int $orderIndex, int $posIndex, int $elemIndex): array
    {
        $errors = [];
        $elemPrefix = "Order #{$orderIndex}, Position #{$posIndex}, Element #{$elemIndex}: ";

        // Required fields for elements
        if (!isset($element['type']) || empty($element['type'])) {
            $errors[] = $elemPrefix . "Missing required field: type";
        }

        // Validate element type
        $validTypes = ['text', 'image', 'slot', 'text_with_image', 'amazon_svg'];
        if (isset($element['type']) && !in_array($element['type'], $validTypes)) {
            $errors[] = $elemPrefix . "Invalid element type: {$element['type']}";
        }

        return $errors;
    }

    private function createImportJob(User $user, string $source, int $totalOrders): OrderImportJob
    {
        $job = new OrderImportJob();
        $job->setUuid($this->uuidService->generateUuid());
        $job->setUser($user);
        $job->setImportStrategy('skip'); // Default strategy for JSON imports - avoid duplicates
        $job->setStatus(OrderImportJob::STATUS_RUNNING);
        $job->setStartedAt(new DateTime());

        // Set filename to avoid NULL constraint violation
        $job->setFilename($source . '_import_' . date('Y-m-d_H-i-s') . '.json');

        $job->setImportStats([
            'source' => $source,
            'total_orders' => $totalOrders,
            'orders_processed' => 0,
            'orders_imported' => 0,
            'orders_updated' => 0,
            'orders_skipped' => 0,
            'positions_created' => 0,
            'errors' => 0,
            'error_details' => []
        ]);

        $this->entityManager->persist($job);
        $this->entityManager->flush();

        return $job;
    }

    private function processBatch(array $orders, User $user, OrderImportResult $result, array $options): void
    {
        foreach ($orders as $orderData) {
            try {
                $this->processSingleOrder($orderData, $user, $result, $options);
            } catch (\Exception $e) {
                $result->addError(
                    $orderData['order_number'] ?? 'unknown',
                    'Failed to process order: ' . $e->getMessage()
                );

                $this->logger->warning('Failed to process order in batch', [
                    'order_number' => $orderData['order_number'] ?? 'unknown',
                    'error' => $e->getMessage()
                ]);
            }
        }
    }

    private function processSingleOrder(array $orderData, User $user, OrderImportResult $result, array $options): void
    {
        $orderNumber = $orderData['order_number'];
        $channel = $orderData['channel'] ?? 'json_import';
        $externalId = $orderData['external_id'] ?? null;

        // Check for existing order
        $existingOrder = null;
        if ($externalId) {
            $existingOrder = $this->orderRepository->findOneBy([
                'externalReference' => $externalId,
                'channel' => $channel,
                'User' => $user
            ]);
        }

        if (!$existingOrder) {
            $existingOrder = $this->orderRepository->findOneBy([
                'order_id' => $orderNumber,
                'channel' => $channel,
                'User' => $user
            ]);
        }

        $strategy = $options['strategy'] ?? 'replace';

        if ($existingOrder) {
            if ($strategy === 'skip') {
                $result->incrementSkipped();
                return;
            }

            // Check if order has task assignments
            $hasTaskAssignments = false;
            foreach ($existingOrder->getOrderPositions() as $position) {
                if ($position->getTaskId() !== null) {
                    $hasTaskAssignments = true;
                    break;
                }
            }

            if ($hasTaskAssignments) {
                $result->incrementSkipped();
                return;
            }

            // Update existing order
            $order = $this->updateExistingOrder($existingOrder, $orderData);
            $result->incrementUpdated();
        } else {
            // Create new order
            $order = $this->createNewOrder($orderData, $user);
            // Importer-Quelle setzen (z.B. 'amazon', 'shopify', 'etsy')
            $order->setImporter($options['importer'] ?? $channel);
            $result->incrementImported();
        }

        // Process order positions
        if (isset($orderData['positions']) && is_array($orderData['positions'])) {
            foreach ($orderData['positions'] as $positionData) {
                try {
                    $position = $this->createOrderPosition($order, $user, $positionData);
                    if ($position) {
                        $result->incrementPositions();
                    }
                } catch (\Exception $e) {
                    $result->addError(
                        $orderNumber,
                        'Failed to create position: ' . $e->getMessage()
                    );
                }
            }
        }
    }

    private function createNewOrder(array $orderData, User $user): Order
    {
        $order = new Order();
        $order->setUuid($this->uuidService->generateUuid());
        $order->setUser($user);
        $order->setOrderId($orderData['order_number']);
        // Use provided channel or default to 'json_import'
        $channel = $orderData['channel'] ?? 'json_import';
        $order->setChannel($channel);
        $order->setChannelName($orderData['channel_name'] ?? ucfirst($channel));

        if (isset($orderData['external_id'])) {
            $order->setExternalReference($orderData['external_id']);
        }

        if (isset($orderData['status'])) {
            $order->setStatus(OrderStatuses::from($orderData['status']));
        } else {
            $order->setStatus(OrderStatuses::ToProcess);
        }

        // Set customer information
        if (isset($orderData['customer']['firstname'])) {
            $order->setFirstname($orderData['customer']['firstname']);
        }
        if (isset($orderData['customer']['lastname'])) {
            $order->setLastname($orderData['customer']['lastname']);
        }

        $this->entityManager->persist($order);

        return $order;
    }

    private function updateExistingOrder(Order $order, array $orderData): Order
    {
        // Update basic fields
        if (isset($orderData['channel_name'])) {
            $order->setChannelName($orderData['channel_name']);
        }

        if (isset($orderData['status'])) {
            $order->setStatus(OrderStatuses::from($orderData['status']));
        }

        // Update customer information
        if (isset($orderData['customer']['firstname'])) {
            $order->setFirstname($orderData['customer']['firstname']);
        }
        if (isset($orderData['customer']['lastname'])) {
            $order->setLastname($orderData['customer']['lastname']);
        }

        // Remove existing positions for replace strategy
        foreach ($order->getOrderPositions() as $position) {
            if ($position->getTaskId() === null) { // Only remove unprocessed positions
                $this->entityManager->remove($position);
            }
        }

        return $order;
    }

    private function createOrderPosition(Order $order, User $user, array $positionData): ?OrderPosition
    {
        $sku = $positionData['sku'] ?? '';
        $externalProductId = $positionData['external_product_id'] ?? null;
        // Use position-specific channel if provided, otherwise fall back to order channel
        $channel = $positionData['channel'] ?? $order->getChannel();
        $title = $positionData['title'] ?? null;

        $this->logger->info('Product matching attempt', [
            'user_id' => $user->getUuid(),
            'order_id' => $order->getOrderId(),
            'position_sku' => $sku,
            'position_title' => $title,
            'position_external_product_id' => $externalProductId,
            'position_channel' => $channel,
            'order_channel' => $order->getChannel()
        ]);

        $product = null;

        // 1. Try to find by SKU if available
        if (!empty($sku)) {
            $product = $this->productRepository->findBySku($sku, $user);

            if ($product) {
                $this->logger->info('Product found via SKU', [
                    'user_id' => $user->getUuid(),
                    'product_id' => $product->getUuid(),
                    'product_name' => $product->getName(),
                    'matched_via' => 'sku'
                ]);
            }
        }

        // 2. Try to find by external product ID and channel (for platform imports)
        if (!$product && $externalProductId && $channel && $channel !== 'json_import') {
            $product = $this->productRepository->findByChannelAndExternalId(
                $channel,
                $externalProductId,
                $user
            );

            if ($product) {
                $this->logger->info('Product found via channel and external_product_id', [
                    'user_id' => $user->getUuid(),
                    'product_id' => $product->getUuid(),
                    'product_name' => $product->getName(),
                    'matched_via' => 'channel_external_id',
                    'channel' => $channel,
                    'external_product_id' => $externalProductId
                ]);
            }
        }

        // 3. Fallback: Try by product title if provided
        if (!$product && $title) {
            $product = $this->productRepository->findOneBy([
                'user_id' => $user,
                'name' => $title
            ]);

            if ($product) {
                $this->logger->info('Product found via title fallback', [
                    'user_id' => $user->getUuid(),
                    'product_id' => $product->getUuid(),
                    'product_name' => $product->getName(),
                    'matched_via' => 'title_fallback',
                    'title' => $title
                ]);
            }
        }

        if (!$product) {
            $errorMsg = sprintf(
                "Product not found - SKU: '%s', Channel: '%s', External ID: '%s', Title: '%s'",
                $sku ?: 'empty',
                $channel ?: 'empty',
                $externalProductId ?: 'empty',
                $title ?: 'empty'
            );

            $this->logger->error('Product matching failed for order position', [
                'user_id' => $user->getUuid(),
                'order_id' => $order->getOrderId(),
                'sku' => $sku,
                'external_product_id' => $externalProductId,
                'channel' => $channel,
                'title' => $title
            ]);

            throw new \RuntimeException($errorMsg);
        }

        $position = new OrderPosition();
        $position->setUuid($this->uuidService->generateUuid());
        $position->setOrderId($order);
        $position->setUserId($user);
        $position->setProductId($product);

        // Set optional fields
        if (isset($positionData['title'])) {
            $position->setTitle($positionData['title']);
        }
        if (isset($positionData['price'])) {
            $position->setPrice((float)$positionData['price']);
        }
        if (isset($positionData['external_reference'])) {
            $position->setExternalReference($positionData['external_reference']);
        }
        if (isset($positionData['external_product_id'])) {
            $position->setExternalProductId($positionData['external_product_id']);
        }

        $this->logger->info('ELEMENTS DEBUG: Processing position elements', [
            'user_id' => $user->getUuid(),
            'order_id' => $order->getOrderId(),
            'has_position_elements' => isset($positionData['elements']) && is_array($positionData['elements']),
            'position_elements_count' => count($positionData['elements'] ?? []),
            'position_elements_data' => $positionData['elements'] ?? null,
            'product_has_elements' => !empty($product->getElements()),
            'product_elements_count' => count($product->getElements() ?? [])
        ]);

        // Process elements - set elements directly from JSON if provided  
        if (isset($positionData['elements']) && is_array(
                $positionData['elements']
            ) && !empty($positionData['elements'])) {
            $productElements = $product->getElements();

            // If product has template elements, use personalization logic
            if (!empty($productElements)) {
                $personalizedElements = $this->personalizeElements($productElements, $positionData['elements']);

                // IMMER amazon_svg Elemente hinzufügen (auch wenn bereits personalisierte Elemente vorhanden sind)
                // Dies ist wichtig für JTL/Amazon Importe, die sowohl Template-Elemente (z.B. "bestellnummer")
                // als auch amazon_svg Elemente haben
                $amazonSvgElements = array_values(
                    array_filter(
                        $positionData['elements'],
                        static fn(array $e): bool => ($e['type'] ?? '') === 'amazon_svg'
                    )
                );
                
                if (!empty($amazonSvgElements)) {
                    $personalizedElements = array_merge($personalizedElements, $amazonSvgElements);
                    $this->logger->info('ELEMENTS DEBUG: Added amazon_svg elements to personalized elements', [
                        'user_id' => $user->getUuid(),
                        'order_id' => $order->getOrderId(),
                        'personalized_count' => count($personalizedElements) - count($amazonSvgElements),
                        'amazon_svg_count' => count($amazonSvgElements),
                        'total_count' => count($personalizedElements)
                    ]);
                }

                $position->setElements($personalizedElements);

                $this->logger->info('ELEMENTS DEBUG: Used personalization logic', [
                    'user_id' => $user->getUuid(),
                    'personalized_elements_count' => count($personalizedElements),
                    'personalized_elements' => $personalizedElements
                ]);

                // Count unique sides
                $sides = [];
                foreach ($personalizedElements as $element) {
                    $sides[$element['side'] ?? 1] = true;
                }
                $position->setSides(count($sides) ?: 1);
            } else {
                // If no product template, use JSON elements directly
                $position->setElements($positionData['elements']);

                $this->logger->info('ELEMENTS DEBUG: Used JSON elements directly', [
                    'user_id' => $user->getUuid(),
                    'elements_count' => count($positionData['elements']),
                    'elements' => $positionData['elements']
                ]);

                // Count unique sides from JSON elements
                $sides = [];
                foreach ($positionData['elements'] as $element) {
                    $sides[$element['side'] ?? 1] = true;
                }
                $position->setSides(count($sides) ?: 1);
            }
        } else {
            // No elements provided in JSON
            $this->logger->info('ELEMENTS DEBUG: No elements in JSON', [
                'user_id' => $user->getUuid()
            ]);

            // If no elements are provided and no elements can be processed, don't import this position
            throw new \RuntimeException(
                'No elements found for position - order cannot be imported without personalization data'
            );
        }

        // Validate that elements were actually set and not empty
        if (empty($position->getElements())) {
            $this->logger->error('ELEMENTS DEBUG: Final elements array is empty', [
                'user_id' => $user->getUuid(),
                'order_id' => $order->getOrderId()
            ]);

            throw new \RuntimeException(
                'No valid elements could be processed for position - order cannot be imported without personalization data'
            );
        }

        $this->logger->info('ELEMENTS DEBUG: Position created successfully with elements', [
            'user_id' => $user->getUuid(),
            'order_id' => $order->getOrderId(),
            'final_elements_count' => count($position->getElements()),
            'final_elements' => $position->getElements()
        ]);

        $this->entityManager->persist($position);

        return $position;
    }

    private function personalizeElements(array $productElements, array $inputElements): array
    {
        $personalizedElements = [];

        $this->logger->info('PERSONALIZATION DEBUG: Starting element personalization', [
            'product_elements_count' => count($productElements),
            'input_elements_count' => count($inputElements),
            'product_elements' => $productElements,
            'input_elements' => $inputElements
        ]);

        // If we have JSON input elements but product has templates, try to match them
        if (!empty($productElements) && !empty($inputElements)) {
            // Try to match by name first
            $inputByName = [];
            foreach ($inputElements as $inputElement) {
                if (isset($inputElement['name'])) {
                    $inputByName[$inputElement['name']] = $inputElement;
                }
            }

            // Match by name if available
            foreach ($productElements as $index => $productElement) {
                $elementName = $productElement['name'] ?? null;

                if ($elementName && isset($inputByName[$elementName])) {
                    $inputElement = $inputByName[$elementName];
                    $personalizedElement = $this->createPersonalizedElement($productElement, $inputElement);
                    if ($personalizedElement) {
                        $personalizedElements[] = $personalizedElement;
                    }
                }
            }

            // If no elements were matched by name, try to match by index and type
            if (empty($personalizedElements)) {
                $this->logger->info('PERSONALIZATION DEBUG: No name matches found, trying index+type matching');

                foreach ($productElements as $index => $productElement) {
                    if (isset($inputElements[$index])) {
                        $inputElement = $inputElements[$index];

                        // Check if types are compatible
                        $productType = $productElement['type'] ?? 'text';
                        $inputType = $inputElement['type'] ?? 'text';

                        // amazon_svg wird NICHT per Index-Matching verarbeitet,
                        // da es separat durch den "raw append" Code hinzugefügt wird
                        // (Verhindert doppeltes Hinzufügen → doppelt so großes SVG)
                        if ($productType === 'amazon_svg' || $inputType === 'amazon_svg') {
                            continue;
                        }

                        if ($productType === $inputType ||
                            ($productType === 'text_with_image' && in_array(
                                    $inputType,
                                    ['text', 'image', 'text_with_image']
                                ))) {
                            $personalizedElement = $this->createPersonalizedElement($productElement, $inputElement);
                            if ($personalizedElement) {
                                $personalizedElements[] = $personalizedElement;
                            }
                        }
                    }
                }
            }
        }

        $this->logger->info('PERSONALIZATION DEBUG: Personalization completed', [
            'personalized_elements_count' => count($personalizedElements),
            'personalized_elements' => $personalizedElements
        ]);

        return $personalizedElements;
    }

    private function createPersonalizedElement(array $productElement, array $inputElement): ?array
    {
        // Create personalized element based on product element
        $personalizedElement = $productElement;
        $personalizedElement['id'] = $productElement['id'] ?? 'el_' . uniqid() . '.' . mt_rand(10000000, 99999999);

        // Use input name if provided, otherwise keep product element name
        if (!empty($inputElement['name'])) {
            $personalizedElement['name'] = $inputElement['name'];
        }
        // If no input name but product element has name, keep product element name (already in $personalizedElement)

        // Apply personalization based on element type
        $elementType = $productElement['type'] ?? 'text';

        switch ($elementType) {
            case 'text':
            case 'slot':
                if (isset($inputElement['text'])) {
                    $personalizedElement['text'] = $inputElement['text'];
                }
                break;

            case 'image':
                if (isset($inputElement['icon'])) {
                    $personalizedElement['icon'] = $inputElement['icon'];
                }
                if (isset($inputElement['svgcode'])) {
                    $personalizedElement['svgcode'] = $inputElement['svgcode'];
                }
                break;

            case 'text_with_image':
                if (isset($inputElement['text'])) {
                    $personalizedElement['text'] = $inputElement['text'];
                }
                if (isset($inputElement['icon'])) {
                    $personalizedElement['icon'] = $inputElement['icon'];
                }
                if (isset($inputElement['svgcode'])) {
                    $personalizedElement['svgcode'] = $inputElement['svgcode'];
                }
                break;

            case 'amazon_svg':
                // SVG-Content und Dateiname aus Input-Element übernehmen
                if (isset($inputElement['svg_content'])) {
                    $personalizedElement['svg_content'] = $inputElement['svg_content'];
                }
                if (isset($inputElement['svg_filename'])) {
                    $personalizedElement['svg_filename'] = $inputElement['svg_filename'];
                }
                if (isset($inputElement['color'])) {
                    $personalizedElement['color'] = $inputElement['color'];
                }
                break;
        }

        // Apply font if specified
        if (isset($inputElement['font'])) {
            $personalizedElement['font'] = $inputElement['font'];
        }

        // Apply alignment if specified
        if (isset($inputElement['alignment'])) {
            $personalizedElement['alignment'] = $inputElement['alignment'];
        }

        // Only include element if it has meaningful content or structure
        $hasContent = false;
        if (in_array($elementType, ['text', 'slot'])) {
            // For pure text elements, require non-empty text
            $hasContent = !empty(trim($personalizedElement['text'] ?? ''));
        } elseif ($elementType === 'image') {
            // For image elements, require non-empty icon or svgcode
            $hasContent = !empty($personalizedElement['icon'] ?? '') || !empty($personalizedElement['svgcode'] ?? '');
        } elseif ($elementType === 'text_with_image') {
            // For text_with_image elements, allow empty text but keep the element structure
            // This handles cases where personalization data is empty but the element template should be preserved
            $hasContent = true; // Always include text_with_image elements as they have a valid structure
        } elseif ($elementType === 'amazon_svg') {
            // Amazon SVG elements immer einschließen - SVG-Content ist im Element gespeichert
            $hasContent = true;
        }

        return $hasContent ? $personalizedElement : null;
    }

    /**
     * Find existing order by channel and identifiers
     */
    public function findExistingOrder(
        User $user,
        string $channel,
        string $orderNumber,
        ?string $externalId = null
    ): ?Order {
        // Check for existing order by external ID first
        if ($externalId) {
            $existingOrder = $this->orderRepository->findOneBy([
                'externalReference' => $externalId,
                'channel' => $channel,
                'User' => $user
            ]);
            if ($existingOrder) {
                return $existingOrder;
            }
        }

        // Fallback: Check by order number
        return $this->orderRepository->findOneBy([
            'order_id' => $orderNumber,
            'channel' => $channel,
            'User' => $user
        ]);
    }

}
