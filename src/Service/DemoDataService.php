<?php

namespace App\Service;

use App\Config\GridOrientations;
use App\Config\OrderStatuses;
use App\Config\SubscriptionPlans;
use App\Config\SvgMode;
use App\Config\TaskStatuses;
use App\Entity\ApiCredential;
use App\Entity\ApiServiceAccess;
use App\Entity\Grid;
use App\Entity\Image;
use App\Entity\Laser;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Entity\ProductChannel;
use App\Entity\ProductType;
use App\Entity\Task;
use App\Entity\User;
use App\Service\ApiServices\ShopifyApiService;
use DateTime;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Yaml\Yaml;

class DemoDataService
{
    private EntityManagerInterface $entityManager;
    private ParameterBagInterface $params;
    private UuidService $uuidService;
    private EncryptionService $encryptionService;
    private LaserManufacturerService $laserManufacturerService;
    private ImageService $imageService;
    private ShopifyApiService $shopifyApiService;
    private OrderImportService $orderImportService;
    private TaskService $taskService;
    private LoggerInterface $logger;
    private SubscriptionService $subscriptionService;

    public function __construct(
        EntityManagerInterface $entityManager,
        ParameterBagInterface $params,
        UuidService $uuidService,
        EncryptionService $encryptionService,
        LaserManufacturerService $laserManufacturerService,
        ImageService $imageService,
        ShopifyApiService $shopifyApiService,
        OrderImportService $orderImportService,
        TaskService $taskService,
        LoggerInterface $logger,
        SubscriptionService $subscriptionService
    ) {
        $this->entityManager = $entityManager;
        $this->params = $params;
        $this->uuidService = $uuidService;
        $this->encryptionService = $encryptionService;
        $this->laserManufacturerService = $laserManufacturerService;
        $this->imageService = $imageService;
        $this->shopifyApiService = $shopifyApiService;
        $this->orderImportService = $orderImportService;
        $this->taskService = $taskService;
        $this->logger = $logger;
        $this->subscriptionService = $subscriptionService;
    }

    public function createDemoDataForUser(User $user): void
    {
        $this->logger->info('=== STARTING DEMO DATA CREATION ===', [
            'user_id' => $user->getUuid(),
            'email' => $user->getEmailAddress(),
            'environment' => $this->params->get('kernel.environment'),
            'project_dir' => $this->params->get('kernel.project_dir')
        ]);

        try {
            // Ensure user has a subscription before creating demo data
            $this->ensureUserHasSubscription($user);

            // Check EntityManager status after subscription handling
            if (!$this->entityManager->isOpen()) {
                $this->logger->error('EntityManager is closed after subscription handling, cannot continue', [
                    'user_id' => $user->getUuid()
                ]);
                throw new RuntimeException('EntityManager closed, cannot create demo data');
            }

            // Load demo data configuration
            $configPath = $this->params->get('kernel.project_dir') . '/config/demo_data.yaml';
            $demoData = Yaml::parseFile($configPath)['demo_data'];

            // Create Lasers
            $this->logger->info('Creating lasers for demo user', ['user_id' => $user->getUuid()]);
            $lasers = $this->createLasers($user, $demoData['lasers']);

            // Create Images
            $this->logger->info('Creating images for demo user', ['user_id' => $user->getUuid()]);
            $images = $this->createImages($user, $demoData['images']);

            // Create Products with Grids
            $this->logger->info('Creating products with grids for demo user', ['user_id' => $user->getUuid()]);
            $this->createProductsWithGrids($user, $demoData['products'], $lasers, $images);

            // Create Shopify API credentials
            //$this->logger->info('Creating Shopify credentials for demo user', ['user_id' => $user->getUuid()]);
            //$this->createShopifyCredentials($user);

            // Grant Shopify API access
            //$this->logger->info('Granting Shopify API access for demo user', ['user_id' => $user->getUuid()]);
            //$this->grantShopifyApiAccess($user);

            // Flush all changes
            $this->logger->info('Flushing entity manager changes', ['user_id' => $user->getUuid()]);
            $this->entityManager->flush();

            // Generate demo orders after all data is created
            $this->logger->info('Generating demo orders for demo user', ['user_id' => $user->getUuid()]);
            $this->generateDemoOrders($user);

            // Try to import Shopify products FIRST (but continue if it fails)
            //$this->logger->info('Starting Shopify product import for demo user', ['user_id' => $user->getUuid()]);
            //try {
            //    $this->importShopifyProducts($user);
            //    $this->addElementsToShopifyProducts($user);

                // Create grids for Shopify products
            //    $this->logger->info('Creating grids for Shopify products for demo user', ['user_id' => $user->getUuid()]);
            //    $this->createGridsForShopifyProducts($user, $lasers);

                // Import Shopify orders AFTER products (orders will only be imported if products match)
            //    $this->logger->info('Starting Shopify order import for demo user', ['user_id' => $user->getUuid()]);
            //    $this->importShopifyOrders($user);
            //} catch (Exception $e) {
            //    $this->logger->warning('Shopify import failed, continuing with demo data creation', [
            //        'user_id' => $user->getUuid(),
            //        'error' => $e->getMessage()
            //    ]);
                // Continue with demo data creation even if Shopify import fails
            //}

            // Create demo tasks for orders
            $this->logger->info('Creating demo tasks for demo user', ['user_id' => $user->getUuid()]);
            $this->createDemoTasks($user);

            $this->logger->info('=== DEMO DATA CREATION COMPLETED ===', [
                'user_id' => $user->getUuid(),
                'email' => $user->getEmailAddress()
            ]);

        } catch (RuntimeException $e) {
            // Handle EntityManager closed errors specifically
            if (str_contains($e->getMessage(), 'EntityManager closed')) {
                $this->logger->error('Demo data creation failed due to closed EntityManager', [
                    'user_id' => $user->getUuid(),
                    'error' => $e->getMessage()
                ]);
                throw $e; // Re-throw to let calling code handle it
            }

            // Handle other runtime exceptions
            $this->logger->error('Demo data creation failed with runtime error', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;

        } catch (Exception $e) {
            $this->logger->error('Demo data creation failed with unexpected error', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Check EntityManager status
            if (!$this->entityManager->isOpen()) {
                $this->logger->error('EntityManager was closed during demo data creation', [
                    'user_id' => $user->getUuid()
                ]);
            }

            throw $e;
        }
    }

    public function generateDemoOrdersForUser(User $user, int $count = 50): int
    {
        try {
            $this->logger->info('Starting demo orders generation for demo user', [
                'user_id' => $user->getUuid(),
                'count' => $count
            ]);

            // Get user's products for order generation
            $products = $this->entityManager->getRepository(Product::class)
                ->findBy(['user_id' => $user]);

            if (empty($products)) {
                $this->logger->warning('No products found for demo user, skipping order generation', [
                    'user_id' => $user->getUuid()
                ]);
                return 0;
            }

            $generatedCount = 0;

            for ($i = 0; $i < $count; $i++) {
                try {
                    $order = $this->createDemoOrder($user, $products);
                    $this->entityManager->persist($order);
                    $generatedCount++;

                    $this->logger->info('Generated demo order', [
                        'user_id' => $user->getUuid(),
                        'order_id' => $order->getOrderId(),
                        'positions_count' => count($order->getOrderPositions())
                    ]);
                } catch (Exception $e) {
                    $this->logger->error('Error generating demo order', [
                        'user_id' => $user->getUuid(),
                        'error' => $e->getMessage()
                    ]);
                }
            }

            $this->entityManager->flush();

            $this->logger->info('Demo orders generation completed successfully', [
                'user_id' => $user->getUuid(),
                'generated_orders' => $generatedCount
            ]);

            return $generatedCount;

        } catch (Exception $e) {
            $this->logger->warning('Failed to generate demo orders for demo user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return 0;
        }
    }

    public function generateTestOrdersForGrid(User $user, Grid $grid, int $count = 10): int
    {
        try {
            $this->logger->info('Starting test orders generation for grid', [
                'user_id' => $user->getUuid(),
                'grid_id' => $grid->getUuid(),
                'grid_name' => $grid->getName(),
                'count' => $count
            ]);

            // Get products from the grid
            $products = $grid->getProductId()->toArray();

            if (empty($products)) {
                $this->logger->warning('No products found in grid, skipping test order generation', [
                    'user_id' => $user->getUuid(),
                    'grid_id' => $grid->getUuid()
                ]);
                return 0;
            }

            $generatedCount = 0;

            for ($i = 0; $i < $count; $i++) {
                try {
                    $order = $this->createTestOrderForGrid($user, $grid, $products);
                    $this->entityManager->persist($order);
                    $generatedCount++;

                    $this->logger->info('Generated test order for grid', [
                        'user_id' => $user->getUuid(),
                        'grid_id' => $grid->getUuid(),
                        'order_id' => $order->getOrderId(),
                        'positions_count' => count($order->getOrderPositions())
                    ]);
                } catch (Exception $e) {
                    $this->logger->error('Error generating test order for grid', [
                        'user_id' => $user->getUuid(),
                        'grid_id' => $grid->getUuid(),
                        'error' => $e->getMessage()
                    ]);
                }
            }

            $this->entityManager->flush();

            $this->logger->info('Test orders generation for grid completed successfully', [
                'user_id' => $user->getUuid(),
                'grid_id' => $grid->getUuid(),
                'generated_orders' => $generatedCount
            ]);

            return $generatedCount;

        } catch (Exception $e) {
            $this->logger->warning('Failed to generate test orders for grid', [
                'user_id' => $user->getUuid(),
                'grid_id' => $grid->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return 0;
        }
    }

    private function generateDemoOrders(User $user): void
    {
        try {
            $this->logger->info('Starting demo orders generation for demo user', [
                'user_id' => $user->getUuid()
            ]);

            // Get user's products for order generation
            $products = $this->entityManager->getRepository(Product::class)
                ->findBy(['user_id' => $user]);

            if (empty($products)) {
                $this->logger->warning('No products found for demo user, skipping order generation', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Filter to get internal products
            $internalProducts = array_filter($products, function ($product) {
                return $product->getProductType() === ProductType::INTERNAL;
            });

            $this->logger->info('Found internal products for guaranteed inclusion', [
                'user_id' => $user->getUuid(),
                'internal_products_count' => count($internalProducts),
                'internal_product_names' => array_map(function ($product) {
                    return $product->getName();
                }, $internalProducts)
            ]);

            $generatedCount = 0;
            $orderCount = 20; // Generate 50 demo orders

            // First, create one order for each internal product to guarantee they all appear
            foreach ($internalProducts as $index => $internalProduct) {
                try {
                    $order = $this->createDemoOrderWithSpecificProduct($user, $products, $internalProduct);
                    $this->entityManager->persist($order);
                    $generatedCount++;

                    $this->logger->info('Generated guaranteed demo order for internal product', [
                        'user_id' => $user->getUuid(),
                        'order_id' => $order->getOrderId(),
                        'guaranteed_product' => $internalProduct->getName(),
                        'positions_count' => count($order->getOrderPositions())
                    ]);
                } catch (Exception $e) {
                    $this->logger->error('Error generating guaranteed demo order', [
                        'user_id' => $user->getUuid(),
                        'product_name' => $internalProduct->getName(),
                        'error' => $e->getMessage()
                    ]);
                }
            }

            // Then generate the remaining orders randomly
            $remainingOrders = $orderCount - count($internalProducts);
            for ($i = 0; $i < $remainingOrders; $i++) {
                try {
                    $order = $this->createDemoOrder($user, $products);
                    $this->entityManager->persist($order);
                    $generatedCount++;

                    $this->logger->info('Generated random demo order', [
                        'user_id' => $user->getUuid(),
                        'order_id' => $order->getOrderId(),
                        'positions_count' => count($order->getOrderPositions())
                    ]);
                } catch (Exception $e) {
                    $this->logger->error('Error generating random demo order', [
                        'user_id' => $user->getUuid(),
                        'error' => $e->getMessage()
                    ]);
                }
            }

            $this->entityManager->flush();

            $this->logger->info('Demo orders generation completed successfully', [
                'user_id' => $user->getUuid(),
                'generated_orders' => $generatedCount,
                'guaranteed_internal_products' => count($internalProducts),
                'random_orders' => $remainingOrders
            ]);

        } catch (Exception $e) {
            $this->logger->warning('Failed to generate demo orders for demo user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            // Continue silently as demo orders are not critical
        }
    }

    private function createLasers(User $user, array $lasersData): array
    {
        $lasers = [];

        foreach ($lasersData as $laserData) {
            $laser = new Laser();
            $laser->setUuid($this->uuidService->generateUuid());
            $laser->setUserId($user);
            $laser->setName($laserData['name']);
            $laser->setExportFolder($laserData['export_folder']);
            $laser->setSvgMode(SvgMode::TRANSFORM);
            // Set default dimensions first
            $defaultWidth = 400.0;
            $defaultHeight = 300.0;
            $laser->setWorkSurfaceWidth($defaultWidth);
            $laser->setWorkSurfaceHeight($defaultHeight);
            $laser->setIsManualDimensions(true);

            // Set manufacturer and model
            if (isset($laserData['manufacturer']) && isset($laserData['model'])) {
                $laser->setManufacturer($laserData['manufacturer']);
                $laser->setModel($laserData['model']);

                // Get dimensions from LaserManufacturerService
                $dimensions = $this->laserManufacturerService->getDimensionsForModel(
                    $laserData['manufacturer'],
                    $laserData['model']
                );

                if ($dimensions) {
                    $laser->setWorkSurfaceWidth($dimensions['width']);
                    $laser->setWorkSurfaceHeight($dimensions['height']);
                    $laser->setIsManualDimensions(false);
                }
            }

            $now = new DateTime();
            $laser->setCtime($now);
            $laser->setMtime($now);

            $this->entityManager->persist($laser);
            $lasers[$laserData['name']] = $laser;
        }

        return $lasers;
    }

    private function createImages(User $user, array $imagesData): array
    {
        $images = [];

        // Get user directory for images
        $userDirectory = $this->imageService->getUserDirectory($user);

        // Create directory if it doesn't exist
        if (!file_exists($userDirectory)) {
            if (!mkdir($userDirectory, 0777, true) && !is_dir($userDirectory)) {
                throw new RuntimeException(sprintf('Directory "%s" was not created', $userDirectory));
            }
        }

        foreach ($imagesData as $imageData) {
            $nameWithoutExtension = pathinfo($imageData['filename'], PATHINFO_FILENAME);

            // Check if image with this name already exists for this user
            $existingImage = $this->entityManager->getRepository(Image::class)
                ->findOneBy(['user' => $user, 'name' => $nameWithoutExtension]);

            if ($existingImage) {
                $this->logger->info('Image already exists for user, skipping creation', [
                    'user_id' => $user->getUuid(),
                    'image_name' => $nameWithoutExtension,
                    'existing_image_id' => $existingImage->getUuid()
                ]);

                // Use existing image
                $images[$imageData['filename']] = $existingImage;
                continue;
            }

            try {
                $image = new Image();
                $image->setUuid($this->uuidService->generateUuid());
                $image->setUser($user);

                // Set name without extension for display
                $image->setName($nameWithoutExtension);

                // Generate unique filename
                $uniqueFilename = $nameWithoutExtension . '-' . uniqid('', true) . '.svg';
                $image->setFilename($uniqueFilename);

                // Save SVG content to file
                $filePath = $userDirectory . '/' . $uniqueFilename;
                file_put_contents($filePath, $imageData['content']);

                $now = new DateTime();
                $image->setCtime($now);
                $image->setMtime($now);

                $this->entityManager->persist($image);
                $images[$imageData['filename']] = $image;

                $this->logger->info('Created new image for user', [
                    'user_id' => $user->getUuid(),
                    'image_name' => $nameWithoutExtension,
                    'image_id' => $image->getUuid()
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Handle race condition where image was created by another process
                $this->logger->warning('Image creation failed due to race condition, using existing image', [
                    'user_id' => $user->getUuid(),
                    'image_name' => $nameWithoutExtension,
                    'error' => $e->getMessage()
                ]);

                // Try to find the existing image again
                $existingImage = $this->entityManager->getRepository(Image::class)
                    ->findOneBy(['user' => $user, 'name' => $nameWithoutExtension]);

                if ($existingImage) {
                    $images[$imageData['filename']] = $existingImage;
                } else {
                    // If we still can't find it, skip this image
                    $this->logger->error('Could not find existing image after race condition', [
                        'user_id' => $user->getUuid(),
                        'image_name' => $nameWithoutExtension
                    ]);
                }
            }
        }

        return $images;
    }

    private function createProductsWithGrids(User $user, array $productsData, array $lasers, array $images): void
    {
        foreach ($productsData as $productData) {
            // Create Product
            $product = new Product();
            $product->setUuid($this->uuidService->generateUuid());
            $product->setUserId($user);
            if (isset($productData['sku'])) {
                $product->setSku($productData['sku']);
            }
            $product->setName($productData['name']);
            $product->setWidth($productData['width']);
            $product->setHeight($productData['height']);

            $product->setSides($productData['sides'] ?? 1);

            // Set product type
            $productType = $productData['product_type'] === 'external'
                ? ProductType::EXTERNAL
                : ProductType::INTERNAL;
            $product->setProductType($productType);

            // Process elements - replace image filenames with UUIDs
            $elements = $productData['elements'] ?? [];
            foreach ($elements as &$element) {
                // Handle image elements
                if ($element['type'] === 'image' && isset($element['text']) && isset($images[$element['text']])) {
                    // Replace filename with image UUID
                    $element['text'] = $images[$element['text']]->getUuid();
                }
                // Handle text_with_image elements
                if ($element['type'] === 'text_with_image' && isset($element['image']) && isset($images[$element['image']])) {
                    // Replace image filename with image UUID
                    $element['image'] = $images[$element['image']]->getUuid();
                }
            }
            $product->setElements($elements);

            $now = new DateTime();
            $product->setCtime($now);
            $product->setMtime($now);

            $this->entityManager->persist($product);

            // Create Grid if defined
            if (isset($productData['grid'])) {
                $gridData = $productData['grid'];

                // Find the laser by name
                $laser = $lasers[$gridData['laser']] ?? null;

                if ($laser) {
                    $grid = new Grid();
                    $grid->setUuid($this->uuidService->generateUuid());
                    $grid->setUserId($user);
                    $grid->setLaserId($laser);
                    $grid->setName($gridData['name']);

                    // Use laser dimensions for grid work surface
                    $grid->setWorkSurfaceWidth($laser->getWorkSurfaceWidth() ?? 400.0);
                    $grid->setWorkSurfaceHeight($laser->getWorkSurfaceHeight() ?? 300.0);

                    $grid->setColumnsMax($gridData['columns']);
                    $grid->setRowsMax($gridData['rows']);
                    $grid->setColumnMargin($gridData['column_margin']);
                    $grid->setRowMargin($gridData['row_margin']);
                    $grid->setStartMarginTop($gridData['start_margin_top']);
                    $grid->setStartMarginLeft($gridData['start_margin_left']);

                    // Set orientation
                    $orientation = $gridData['orientation'] === 'vertical'
                        ? GridOrientations::Vertical
                        : GridOrientations::Horizontal;
                    $grid->setProductOrientation($orientation);

                    $grid->setCtime($now);
                    $grid->setMtime($now);

                    // Add product to grid
                    $grid->addProductId($product);

                    $this->entityManager->persist($grid);
                }
            }
        }
    }

    private function createShopifyCredentials(User $user): void
    {
        try {
            $this->logger->info('Creating Shopify credentials for demo user', [
                'user_id' => $user->getUuid(),
                'email' => $user->getEmailAddress()
            ]);

            $apiCredential = new ApiCredential();
            $apiCredential->setUuid($this->uuidService->generateUuid());
            $apiCredential->setUser($user);
            $apiCredential->setService('shopify');
            $apiCredential->setUsername('mw4mgm-m4.myshopify.com');

            // Set the decrypted token as password for ShopifyApiService to find it
            $decryptedToken = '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';
            $apiCredential->setPassword($decryptedToken);

            // Also store the encrypted version for security
            $apiCredential->setEncryptedPassword('9bSTfcO1mRPrxdLPj9KBxGMway9wRUk3c2pReXhocmFDUngyU3VMR2pvSEFKUllaR2Y4dHJvN1kyZ2kvcE8wVk43K1owVFE5Nkd5VmE0eWM=');

            // Set additional parameters from the provided JSON data
            $additionalParams = [
                'url' => 'mw4mgm-m4.myshopify.com',
                'token' => $decryptedToken, // Add token to additional params as well
                'gravur_field' => 'Engraving Text',
                'font_field' => '',
                'icon_field' => 'Icon',
                'svg_code_field' => 'SVG Code',
                'gravur_field2' => '',
                'font_field2' => '',
                'icon_field2' => '',
                'svg_code_field2' => '',
                'gravur_field3' => '',
                'font_field3' => '',
                'icon_field3' => '',
                'svg_code_field3' => '',
                'gravur_field4' => '',
                'font_field4' => '',
                'icon_field4' => '',
                'svg_code_field4' => ''
            ];
            $apiCredential->setAdditionalParams($additionalParams);

            $now = new DateTime();
            $apiCredential->setCtime($now);
            $apiCredential->setMtime($now);

            $this->entityManager->persist($apiCredential);

            $this->logger->info('Shopify credentials created successfully', [
                'user_id' => $user->getUuid(),
                'credential_id' => $apiCredential->getUuid()
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to create Shopify credentials for demo user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Don't throw the exception to avoid breaking the demo data creation process
        }
    }

    private function importShopifyProducts(User $user): void
    {
        try {
            $this->logger->info('Starting Shopify product import for demo user', [
                'user_id' => $user->getUuid()
            ]);

            // Initialize Shopify API service for this user
            if (!$this->shopifyApiService->initializeForUser($user->getUuid())) {
                $this->logger->error('Failed to initialize Shopify API service for user', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Test connection first
            if (!$this->shopifyApiService->testConnection()) {
                $this->logger->error('Shopify API connection test failed for user', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Get products from Shopify (limit to 100 for demo)
            $shopifyProducts = $this->shopifyApiService->getProducts(100);

            $importedCount = 0;
            $existingCount = 0;
            $errorCount = 0;

            foreach ($shopifyProducts as $shopifyProduct) {
                try {
                    // Check if product already exists via ProductChannel
                    $existingProduct = $this->entityManager->getRepository(Product::class)
                        ->findByChannelAndExternalId('shopify', (string)$shopifyProduct['id'], $user);

                    if ($existingProduct) {
                        $existingCount++;
                        continue;
                    }

                    // Map Shopify product to our Product entity
                    $product = $this->shopifyApiService->mapProductToEntity($shopifyProduct);
                    $product->setUserId($user);
                    $product->setUuid($this->uuidService->generateUuid());

                    $now = new DateTime();
                    $product->setCtime($now);
                    $product->setMtime($now);

                    $this->entityManager->persist($product);
                    $importedCount++;

                } catch (Exception $e) {
                    $this->logger->error('Failed to import Shopify product', [
                        'user_id' => $user->getUuid(),
                        'product_id' => $shopifyProduct['id'] ?? 'unknown',
                        'error' => $e->getMessage()
                    ]);
                    $errorCount++;
                }
            }

            // Flush all imported products
            if ($importedCount > 0) {
                $this->entityManager->flush();
            }

            $this->logger->info('Shopify product import completed successfully', [
                'user_id' => $user->getUuid(),
                'imported' => $importedCount,
                'existing' => $existingCount,
                'errors' => $errorCount,
                'total_processed' => count($shopifyProducts)
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to execute Shopify product import for demo user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function importShopifyOrders(User $user): void
    {
        try {
            $this->logger->info('Starting Shopify order import for demo user', [
                'user_id' => $user->getUuid()
            ]);

            // Initialize Shopify API service for this user
            if (!$this->shopifyApiService->initializeForUser($user->getUuid())) {
                $this->logger->error('Failed to initialize Shopify API service for order import', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Test connection first
            if (!$this->shopifyApiService->testConnection()) {
                $this->logger->error('Shopify API connection test failed for order import', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Get orders from Shopify API (limit to 50 for demo)
            $shopifyOrders = $this->shopifyApiService->getOrders(50, null, 'any', false);

            if (empty($shopifyOrders)) {
                $this->logger->info('No Shopify orders found for demo user', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Convert Shopify orders to our JSON format and use OrderImportService
            $orderData = [
                'orders' => []
            ];

            foreach ($shopifyOrders as $index => $shopifyOrder) {
                // Convert Shopify order format to our internal JSON format
                $this->logger->info('Processing Shopify order for demo import', [
                    'user_id' => $user->getUuid(),
                    'order_index' => $index,
                    'shopify_order_id' => $shopifyOrder['id'] ?? 'unknown',
                    'order_number' => $shopifyOrder['order_number'] ?? $shopifyOrder['name'] ?? null,
                    'line_items_count' => count($shopifyOrder['line_items'] ?? []),
                    'has_customer' => isset($shopifyOrder['customer'])
                ]);

                $order = [
                    'external_id' => (string)$shopifyOrder['id'],
                    'order_number' => $shopifyOrder['order_number'] ?? $shopifyOrder['name'] ?? (string)$shopifyOrder['id'],
                    'channel' => 'shopify',
                    'customer' => [
                        'firstname' => $shopifyOrder['customer']['first_name'] ?? '',
                        'lastname' => $shopifyOrder['customer']['last_name'] ?? ''
                    ],
                    'positions' => []
                ];

                // Process line items
                if (isset($shopifyOrder['line_items']) && is_array($shopifyOrder['line_items'])) {
                    foreach ($shopifyOrder['line_items'] as $lineItem) {
                        // Try multiple SKU sources and fallback to product title if no SKU
                        $sku = $lineItem['sku'] ?? $lineItem['variant_sku'] ?? null;

                        // If no SKU, try to use product title or variant title as fallback
                        if (!$sku || trim($sku) === '') {
                            $sku = $lineItem['title'] ?? $lineItem['variant_title'] ?? $lineItem['name'] ?? null;
                        }

                        // If still no usable identifier, use line item ID as last resort
                        if (!$sku || trim($sku) === '') {
                            $sku = 'SHOPIFY_ITEM_' . $lineItem['id'];
                        }

                        $this->logger->debug('Processing Shopify line item for demo order import', [
                            'line_item_id' => $lineItem['id'],
                            'original_sku' => $lineItem['sku'] ?? null,
                            'variant_sku' => $lineItem['variant_sku'] ?? null,
                            'title' => $lineItem['title'] ?? null,
                            'final_sku' => $sku
                        ]);

                        // Debug logging to understand the structure
                        $this->logger->info('Shopify line item structure for product matching', [
                            'line_item_id' => $lineItem['id'],
                            'variant_id' => $lineItem['variant_id'] ?? 'not_set',
                            'product_id' => $lineItem['product_id'] ?? 'not_set',
                            'variant_product_id' => isset($lineItem['variant']['product']['id']) ? $lineItem['variant']['product']['id'] : 'not_set',
                            'available_keys' => array_keys($lineItem)
                        ]);

                        // Try multiple sources for product ID
                        $externalProductId = null;
                        if (isset($lineItem['product_id'])) {
                            $externalProductId = (string)$lineItem['product_id'];
                        } elseif (isset($lineItem['variant']['product']['id'])) {
                            $externalProductId = $this->extractGid($lineItem['variant']['product']['id']);
                        } elseif (isset($lineItem['variant_id'])) {
                            // As fallback, try to use variant_id
                            $externalProductId = (string)$lineItem['variant_id'];
                        }

                        $this->logger->info('Determined external_product_id for matching', [
                            'line_item_id' => $lineItem['id'],
                            'final_external_product_id' => $externalProductId,
                            'sku' => $sku
                        ]);

                        $position = [
                            'sku' => $sku,
                            'title' => $lineItem['title'] ?? '',
                            'external_product_id' => $externalProductId,
                            'external_reference' => (string)$lineItem['id'],
                            'elements' => []
                        ];

                        // Extract personalization from line item properties
                        if (isset($lineItem['properties']) && is_array($lineItem['properties'])) {
                            foreach ($lineItem['properties'] as $property) {
                                if (isset($property['name']) && isset($property['value'])) {
                                    $propertyName = strtolower($property['name']);

                                    // Map Shopify properties to our element structure
                                    if (str_contains($propertyName, 'engraving') || str_contains(
                                            $propertyName,
                                            'text'
                                        )) {
                                        $position['elements'][] = [
                                            'type' => 'text',
                                            'text' => $property['value']
                                        ];
                                    }
                                }
                            }
                        }

                        $order['positions'][] = $position;
                    }
                }

                $this->logger->info('Processed Shopify order positions for demo import', [
                    'user_id' => $user->getUuid(),
                    'order_index' => $index,
                    'shopify_order_id' => $shopifyOrder['id'] ?? 'unknown',
                    'positions_created' => count($order['positions']),
                    'will_be_imported' => !empty($order['positions'])
                ]);

                if (!empty($order['positions'])) {
                    $orderData['orders'][] = $order;
                }
            }

            if (empty($orderData['orders'])) {
                $this->logger->info('No processable Shopify orders found for demo user', [
                    'user_id' => $user->getUuid(),
                    'total_shopify_orders' => count($shopifyOrders)
                ]);
                return;
            }

            // Use the new OrderImportService to import the converted orders
            $result = $this->orderImportService->importFromJson(
                $orderData,
                $user,
                'shopify_demo',
                ['strategy' => 'skip', 'batch_size' => 10]
            );

            $this->logger->info('Shopify order import completed successfully', [
                'user_id' => $user->getUuid(),
                'imported' => $result->getImportedCount(),
                'updated' => $result->getUpdatedCount(),
                'skipped' => $result->getSkippedCount(),
                'errors' => $result->getErrorCount(),
                'total_processed' => $result->getTotalProcessed()
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to execute Shopify order import for demo user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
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

    private function grantShopifyApiAccess(User $user): void
    {
        try {
            $this->logger->info('Granting Shopify API access for demo user', [
                'user_id' => $user->getUuid()
            ]);

            // Check if user already has access to Shopify service
            $existingAccess = $this->entityManager->getRepository(ApiServiceAccess::class)
                ->findOneBy([
                    'user' => $user,
                    'service' => 'shopify'
                ]);

            if ($existingAccess) {
                $this->logger->info('User already has Shopify API access', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Create new API service access grant
            $access = new ApiServiceAccess();
            $access->setUuid($this->uuidService->generateUuid());
            $access->setUser($user);
            $access->setService('shopify');
            $access->setAccessReason('demo_account');
            $access->setExpiresAt(null); // No expiration for demo accounts
            $access->setCreatedAt(new DateTime());
            $access->setUpdatedAt(new DateTime());

            $this->entityManager->persist($access);
            // Don't flush here - will be flushed with other entities

            $this->logger->info('Shopify API access granted successfully', [
                'user_id' => $user->getUuid(),
                'access_id' => $access->getUuid()
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to grant Shopify API access for demo user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function addElementsToShopifyProducts(User $user): void
    {
        try {
            $this->logger->info('Adding demo elements to Shopify products for demo user', [
                'user_id' => $user->getUuid()
            ]);

            // Load demo data configuration for Shopify products
            $configPath = $this->params->get('kernel.project_dir') . '/config/demo_data.yaml';
            $demoData = Yaml::parseFile($configPath)['demo_data'];
            $shopifyProductsConfig = $demoData['shopify_products'] ?? [];

            // Create a mapping by external article number
            $shopifyConfigMap = [];
            foreach ($shopifyProductsConfig as $config) {
                // Check if the config has the required fields
                if (isset($config['product_channels']) && is_array($config['product_channels'])) {
                    foreach ($config['product_channels'] as $channel) {
                        if ($channel['channel'] === 'shopify' && isset($channel['external_article_number'])) {
                            $shopifyConfigMap[$channel['external_article_number']] = $config;
                        }
                    }
                }
            }

            // Find all external (Shopify) products for this user
            $shopifyProducts = $this->entityManager->getRepository(Product::class)
                ->findBy([
                    'user_id' => $user,
                    'product_type' => ProductType::EXTERNAL
                ]);

            $updatedCount = 0;

            foreach ($shopifyProducts as $product) {
                // Try to get external article number from Shopify ProductChannel
                $articleNumber = $product->getExternalArticleNumberForChannel('shopify');
                $config = $shopifyConfigMap[$articleNumber] ?? null;

                if ($config) {
                    // Use configuration from demo_data.yaml
                    $product->setWidth($config['width']);
                    $product->setHeight($config['height']);
                    $product->setSides($config['sides']);

                    // Process elements - replace image filenames with UUIDs
                    $elements = $config['elements'] ?? [];
                    $images = $this->getImageMapping($user);

                    foreach ($elements as &$element) {
                        // Add unique ID if not present
                        if (!isset($element['id'])) {
                            $element['id'] = 'el_' . uniqid() . '.' . mt_rand(10000000, 99999999);
                        }

                        // Handle text_with_image elements
                        if ($element['type'] === 'text_with_image' && isset($element['image']) && isset($images[$element['image']])) {
                            // Replace image filename with image UUID
                            $element['image'] = $images[$element['image']]->getUuid();
                        }
                    }
                    $product->setElements($elements);

                    $product->setMtime(new DateTime());
                    $this->entityManager->persist($product);
                    $updatedCount++;
                } else {
                    // Only add elements if product doesn't have any yet, but keep the 100x100 dimensions from ShopifyApiService
                    $existingElements = $product->getElements();
                    if (empty($existingElements)) {
                        $demoElement = [
                            'id' => 'el_' . uniqid('', true) . '.' . mt_rand(10000000, 99999999),
                            'type' => 'text_with_image',
                            'color' => '00',
                            'width' => 0,
                            'height' => 0,
                            'top' => 0,
                            'font_size' => 12,
                            'font' => 'Go Noto Kurrent-Regular',
                            'max_chars' => '',
                            'text' => 'test',
                            'alignment' => 'center',
                            'vertical_alignment' => 'middle',
                            'border_distance' => 0,
                            'side' => 1
                        ];

                        $product->setElements([$demoElement]);
                        $product->setMtime(new DateTime());
                        $this->entityManager->persist($product);
                        $updatedCount++;
                    }
                }
            }

            if ($updatedCount > 0) {
                $this->entityManager->flush();
            }

            $this->logger->info('Successfully added demo elements to Shopify products', [
                'user_id' => $user->getUuid(),
                'updated_products' => $updatedCount
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to add demo elements to Shopify products', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function getImageMapping(User $user): array
    {
        $images = [];
        $imageEntities = $this->entityManager->getRepository(Image::class)
            ->findBy(['user' => $user]);

        foreach ($imageEntities as $image) {
            // Map by original filename (without unique suffix)
            $originalName = preg_replace('/-[a-f0-9]+(\.[a-f0-9]+)?\.svg$/', '.svg', $image->getFilename());
            $images[$originalName] = $image;
        }

        return $images;
    }

    private function createDemoOrder(User $user, array $products): Order
    {
        // Demo data arrays (same as in ImportDemoOrdersCommand)
        $firstNames = [
            'Max',
            'Anna',
            'Peter',
            'Julia',
            'Thomas',
            'Sarah',
            'Michael',
            'Laura',
            'Daniel',
            'Lisa',
            'Christian',
            'Maria',
            'Alexander',
            'Sandra',
            'Stefan',
            'Nicole',
            'Martin',
            'Claudia',
            'Andreas',
            'Sabine'
        ];

        $lastNames = [
            'Müller',
            'Schmidt',
            'Schneider',
            'Fischer',
            'Weber',
            'Meyer',
            'Wagner',
            'Becker',
            'Schulz',
            'Hoffmann',
            'Schäfer',
            'Koch',
            'Bauer',
            'Richter',
            'Klein',
            'Wolf',
            'Schröder',
            'Neumann',
            'Schwarz',
            'Zimmermann'
        ];

        $channels = [
            'amazon_demo' => 'Amazon Demo',
            'etsy_demo' => 'Etsy Demo',
            'ebay_demo' => 'eBay Demo',
            'shopify_demo' => 'Shopify Demo',
            'jtl_demo' => 'JTL Demo',
            'sap_demo' => 'SAP Business One Demo',
            'billbee_demo' => 'Billbee Demo',
            'shopware_demo' => 'Shopware Demo',
            'woocommerce_demo' => 'Woo Commerce Demo',
        ];

        $orderPrefixes = [
            'amazon_demo' => 'AMZ-DEMO',
            'etsy_demo' => 'ETSY-DEMO',
            'ebay_demo' => 'EBAY-DEMO',
            'shopify_demo' => 'SHOP-DEMO',
            'jtl_demo' => 'JTL-DEMO',
            'sap_demo' => 'SAP-DEMO',
            'billbee_demo' => 'BILL-DEMO',
            'shopware_demo' => 'SW-DEMO',
            'woocommerce_demo' => 'WOO-DEMO',
        ];

        // Filter products to only include internal products that have grids
        $internalProducts = array_filter($products, function ($product) {
            return $product->getProductType() === ProductType::INTERNAL;
        });

        // If no internal products available, fall back to all products
        $availableProducts = !empty($internalProducts) ? $internalProducts : $products;

        // Ensure ALL internal products appear in orders by forcing their inclusion
        // This guarantees that every internal product will have OrderPositions for task creation
        if (!empty($internalProducts)) {
            $availableProducts = $internalProducts; // Use ALL internal products
        }

        // Random channel
        $channelKeys = array_keys($channels);
        $channel = $channelKeys[array_rand($channelKeys)];
        $channelName = $channels[$channel];

        // Generate order ID
        $timestamp = time();
        $randomNum = rand(1000, 9999);
        $orderId = $orderPrefixes[$channel] . '-' . $timestamp . '-' . $randomNum;

        // Create order
        $order = new Order();
        $order->setUuid($this->uuidService->generateUuid());
        $order->setUser($user);
        $order->setOrderId($orderId);
        $order->setExternalReference($orderId);
        $order->setChannel($channel);
        $order->setChannelName($channelName);

        // Always set status to ToProcess for demo orders
        $order->setStatus(OrderStatuses::ToProcess);

        // Random customer
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $order->setFirstname($firstName);
        $order->setLastname($lastName);

        // Random creation time (within last 30 days)
        $daysAgo = rand(0, 30);
        $hoursAgo = rand(0, 23);
        $minutesAgo = rand(0, 59);
        $createdAt = new DateTime();
        $createdAt->modify('-' . $daysAgo . ' days');
        $createdAt->modify('-' . $hoursAgo . ' hours');
        $createdAt->modify('-' . $minutesAgo . ' minutes');

        $order->setCtime($createdAt);
        $order->setMtime($createdAt);

        // Add order positions (1-3 products per order) - only from internal products
        $positionCount = rand(1, min(3, count($availableProducts)));
        $availableProductsArray = array_values($availableProducts);
        $selectedProductIndices = array_rand($availableProductsArray, $positionCount);
        if (!is_array($selectedProductIndices)) {
            $selectedProductIndices = [$selectedProductIndices];
        }

        foreach ($selectedProductIndices as $productIndex) {
            $product = $availableProductsArray[$productIndex];

            $position = new OrderPosition();
            $position->setUuid($this->uuidService->generateUuid());
            $position->setOrderId($order);
            $position->setProductId($product);
            $position->setUserId($user);

            // Create multiple OrderPositions if quantity > 1
            $quantity = rand(1, 5);

            // For now, create just one position (quantity handling will be done at import level)
            // The quantity logic is now handled by creating multiple OrderPosition entries

            // Random price (10-200 EUR)
            $price = rand(1000, 20000) / 100;
            $position->setPrice($price);

            // Set sides based on product
            $position->setSides($product->getSides() ?? 1);

            // Random personalization elements
            $elements = $this->generatePersonalizationElements($product);
            if (!empty($elements)) {
                $position->setElements($elements);
            }

            $position->setCtime($createdAt);
            $position->setMtime($createdAt);

            $this->entityManager->persist($position);
            $order->addOrderPosition($position);
        }

        return $order;
    }

    private function createDemoOrderWithSpecificProduct(User $user, array $products, Product $guaranteedProduct): Order
    {
        // Demo data arrays (same as in createDemoOrder)
        $firstNames = [
            'Max',
            'Anna',
            'Peter',
            'Julia',
            'Thomas',
            'Sarah',
            'Michael',
            'Laura',
            'Daniel',
            'Lisa',
            'Christian',
            'Maria',
            'Alexander',
            'Sandra',
            'Stefan',
            'Nicole',
            'Martin',
            'Claudia',
            'Andreas',
            'Sabine'
        ];

        $lastNames = [
            'Müller',
            'Schmidt',
            'Schneider',
            'Fischer',
            'Weber',
            'Meyer',
            'Wagner',
            'Becker',
            'Schulz',
            'Hoffmann',
            'Schäfer',
            'Koch',
            'Bauer',
            'Richter',
            'Klein',
            'Wolf',
            'Schröder',
            'Neumann',
            'Schwarz',
            'Zimmermann'
        ];

        $channels = [
            'amazon_demo' => 'Amazon Demo',
            'etsy_demo' => 'Etsy Demo',
            'ebay_demo' => 'eBay Demo',
            'shopify_demo' => 'Shopify Demo'
        ];

        $orderPrefixes = [
            'amazon_demo' => 'AMZ-DEMO',
            'etsy_demo' => 'ETSY-DEMO',
            'ebay_demo' => 'EBAY-DEMO',
            'shopify_demo' => 'SHOP-DEMO'
        ];

        // Random channel
        $channelKeys = array_keys($channels);
        $channel = $channelKeys[array_rand($channelKeys)];
        $channelName = $channels[$channel];

        // Generate order ID
        $timestamp = time();
        $randomNum = rand(1000, 9999);
        $orderId = $orderPrefixes[$channel] . '-' . $timestamp . '-' . $randomNum;

        // Create order
        $order = new Order();
        $order->setUuid($this->uuidService->generateUuid());
        $order->setUser($user);
        $order->setOrderId($orderId);
        $order->setExternalReference($orderId);
        $order->setChannel($channel);
        $order->setChannelName($channelName);

        // Always set status to ToProcess for demo orders
        $order->setStatus(OrderStatuses::ToProcess);

        // Random customer
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $order->setFirstname($firstName);
        $order->setLastname($lastName);

        // Random creation time (within last 30 days)
        $daysAgo = rand(0, 30);
        $hoursAgo = rand(0, 23);
        $minutesAgo = rand(0, 59);
        $createdAt = new DateTime();
        $createdAt->modify('-' . $daysAgo . ' days');
        $createdAt->modify('-' . $hoursAgo . ' hours');
        $createdAt->modify('-' . $minutesAgo . ' minutes');

        $order->setCtime($createdAt);
        $order->setMtime($createdAt);

        // First, add the guaranteed product
        $position = new OrderPosition();
        $position->setUuid($this->uuidService->generateUuid());
        $position->setOrderId($order);
        $position->setProductId($guaranteedProduct);
        $position->setUserId($user);

        // Create multiple OrderPositions if quantity > 1
        $quantity = rand(1, 5);

        // For now, create just one position (quantity handling will be done at import level)
        // The quantity logic is now handled by creating multiple OrderPosition entries

        // Random price (10-200 EUR)
        $price = rand(1000, 20000) / 100;
        $position->setPrice($price);

        // Set sides based on product
        $position->setSides($guaranteedProduct->getSides() ?? 1);

        // Random personalization elements
        $elements = $this->generatePersonalizationElements($guaranteedProduct);
        if (!empty($elements)) {
            $position->setElements($elements);
        }

        $position->setCtime($createdAt);
        $position->setMtime($createdAt);

        $this->entityManager->persist($position);
        $order->addOrderPosition($position);

        // Optionally add 1-2 more random products to make the order more realistic
        $additionalProductCount = rand(0, 2);
        if ($additionalProductCount > 0) {
            // Filter products to only include internal products
            $internalProducts = array_filter($products, function ($product) use ($guaranteedProduct) {
                return $product->getProductType() === ProductType::INTERNAL && $product !== $guaranteedProduct;
            });

            if (!empty($internalProducts)) {
                $availableProductsArray = array_values($internalProducts);
                $selectedProductIndices = array_rand($availableProductsArray,
                    min($additionalProductCount, count($availableProductsArray)));
                if (!is_array($selectedProductIndices)) {
                    $selectedProductIndices = [$selectedProductIndices];
                }

                foreach ($selectedProductIndices as $productIndex) {
                    $product = $availableProductsArray[$productIndex];

                    $additionalPosition = new OrderPosition();
                    $additionalPosition->setUuid($this->uuidService->generateUuid());
                    $additionalPosition->setOrderId($order);
                    $additionalPosition->setProductId($product);
                    $additionalPosition->setUserId($user);

                    // Create multiple OrderPositions if quantity > 1
                    $quantity = rand(1, 3);

                    // For now, create just one position (quantity handling will be done at import level)
                    // The quantity logic is now handled by creating multiple OrderPosition entries

                    // Random price (10-200 EUR)
                    $price = rand(1000, 20000) / 100;
                    $additionalPosition->setPrice($price);

                    // Set sides based on product
                    $additionalPosition->setSides($product->getSides() ?? 1);

                    // Random personalization elements
                    $elements = $this->generatePersonalizationElements($product);
                    if (!empty($elements)) {
                        $additionalPosition->setElements($elements);
                    }

                    $additionalPosition->setCtime($createdAt);
                    $additionalPosition->setMtime($createdAt);

                    $this->entityManager->persist($additionalPosition);
                    $order->addOrderPosition($additionalPosition);
                }
            }
        }

        return $order;
    }

    private function createTestOrderForGrid(User $user, Grid $grid, array $products): Order
    {
        // Demo data arrays for test orders
        $firstNames = [
            'Max',
            'Anna',
            'Peter',
            'Julia',
            'Thomas',
            'Sarah',
            'Michael',
            'Laura',
            'Daniel',
            'Lisa',
            'Christian',
            'Maria',
            'Alexander',
            'Sandra',
            'Stefan',
            'Nicole',
            'Martin',
            'Claudia',
            'Andreas',
            'Sabine'
        ];

        $lastNames = [
            'Müller',
            'Schmidt',
            'Schneider',
            'Fischer',
            'Weber',
            'Meyer',
            'Wagner',
            'Becker',
            'Schulz',
            'Hoffmann',
            'Schäfer',
            'Koch',
            'Bauer',
            'Richter',
            'Klein',
            'Wolf',
            'Schröder',
            'Neumann',
            'Schwarz',
            'Zimmermann'
        ];

        // Use fixed "test" channel for all test orders
        $channel = 'test';
        $channelName = 'Test';

        // Generate order ID with grid reference
        $timestamp = time();
        $randomNum = rand(1000, 9999);
        $orderId = 'TEST-' . substr($grid->getName(), 0, 5) . '-' . $timestamp . '-' . $randomNum;

        // Create order
        $order = new Order();
        $order->setUuid($this->uuidService->generateUuid());
        $order->setUser($user);
        $order->setOrderId($orderId);
        $order->setExternalReference($orderId);
        $order->setChannel($channel);
        $order->setChannelName($channelName);

        // Always set status to ToProcess for test orders
        $order->setStatus(OrderStatuses::ToProcess);

        // Random customer
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $order->setFirstname($firstName);
        $order->setLastname($lastName);

        // Random creation time (within last 7 days for test orders)
        $daysAgo = rand(0, 7);
        $hoursAgo = rand(0, 23);
        $minutesAgo = rand(0, 59);
        $createdAt = new DateTime();
        $createdAt->modify('-' . $daysAgo . ' days');
        $createdAt->modify('-' . $hoursAgo . ' hours');
        $createdAt->modify('-' . $minutesAgo . ' minutes');

        $order->setCtime($createdAt);
        $order->setMtime($createdAt);

        // Add order positions (1-2 products per order from the grid)
        $positionCount = rand(1, min(2, count($products)));
        $selectedProducts = array_rand($products, $positionCount);
        if (!is_array($selectedProducts)) {
            $selectedProducts = [$selectedProducts];
        }

        foreach ($selectedProducts as $productIndex) {
            $product = $products[$productIndex];

            $position = new OrderPosition();
            $position->setUuid($this->uuidService->generateUuid());
            $position->setOrderId($order);
            $position->setProductId($product);
            $position->setUserId($user);

            // Create multiple OrderPositions if quantity > 1
            $quantity = rand(1, 3);

            // For now, create just one position (quantity handling will be done at import level)
            // The quantity logic is now handled by creating multiple OrderPosition entries

            // Random price (10-150 EUR)
            $price = rand(1000, 15000) / 100;
            $position->setPrice($price);

            // Set sides based on product
            $position->setSides($product->getSides() ?? 1);

            // Generate personalization elements
            $elements = $this->generatePersonalizationElements($product);
            if (!empty($elements)) {
                $position->setElements($elements);
            }

            $position->setCtime($createdAt);
            $position->setMtime($createdAt);

            $this->entityManager->persist($position);
            $order->addOrderPosition($position);
        }

        return $order;
    }

    private function generatePersonalizationElements(Product $product): array
    {
        $elements = [];
        $productElements = $product->getElements() ?? [];

        // Generate personalization based on product elements
        foreach ($productElements as $index => $element) {
            // Start with a complete copy of the product element
            $personalized = [
                'id' => $element['id'] ?? 'el_' . uniqid() . '.' . mt_rand(10000000, 99999999),
                'type' => $element['type'] ?? 'text',
                'color' => $element['color'] ?? '00',
                'width' => $element['width'] ?? 0,
                'height' => $element['height'] ?? 0,
                'top' => $element['top'] ?? 0,
                'font_size' => $element['font_size'] ?? 12,
                'font' => $element['font'] ?? 'Go Noto Kurrent-Regular',
                'max_chars' => $element['max_chars'] ?? null,
                'text' => $element['text'] ?? '',
                'alignment' => $element['alignment'] ?? 'center',
                'vertical_alignment' => $element['vertical_alignment'] ?? 'middle',
                'border_distance' => $element['border_distance'] ?? 0,
                'side' => $element['side'] ?? 1
            ];

            // Preserve vertical_alignment from original element if it exists
            if (isset($element['vertical_alignment'])) {
                $personalized['vertical_alignment'] = $element['vertical_alignment'];
            }


            // Add additional fields if they exist in the original element
            if (isset($element['image'])) {
                $personalized['image'] = $element['image'];
            }
            if (isset($element['image_position'])) {
                $personalized['image_position'] = $element['image_position'];
            }
            if (isset($element['icon'])) {
                $personalized['icon'] = $element['icon'];
            }

            // Handle text personalization - only override the text field
            if ($element['type'] === 'text' || $element['type'] === 'text_with_image') {
                // Generate random personalization text based on product type
                $productName = strtolower($product->getName());

                if (str_contains($productName, 'schlüsselanhänger')) {
                    $personalized['text'] = $this->generateKeyringText();
                } elseif (str_contains($productName, 'kugelschreiber')) {
                    $personalized['text'] = $this->generatePenText();
                } elseif (str_contains($productName, 'namensschild')) {
                    $personalized['text'] = $this->generateNameplateText();
                } elseif (str_contains($productName, 'türschild')) {
                    $personalized['text'] = $this->generateDoorSignText();
                } elseif (str_contains($productName, 'weinflaschen')) {
                    $personalized['text'] = $this->generateWineText();
                } elseif (str_contains($productName, 'hundemarke')) {
                    $personalized['text'] = $this->generateDogTagText($element['side'] ?? 1);
                } else {
                    // Generic text
                    $personalized['text'] = $this->generateGenericText();
                }
            }

            // For text_with_image elements, also generate a random SVG icon
            if ($element['type'] === 'text_with_image') {
                $randomIcon = $this->getRandomSvgIcon($product->getUserId());
                if ($randomIcon) {
                    $personalized['icon'] = $randomIcon;
                }
            }

            // For image elements, keep the original text/image reference
            if ($element['type'] === 'image') {
                // Keep the original image reference (UUID)
                $personalized['text'] = $element['text'] ?? '';
            }

            $elements[] = $personalized;
        }

        return $elements;
    }

    private function generateKeyringText(): string
    {
        $texts = [
            'Sevgilim için',
            'Najlepszy tata na świecie',
            'La mejor mamá',
            'Traumfrau',
            'Lieblingsmensch',
            'Glücksbringer',
            'Beschermengel',
            'Familie Mustermann',
            '只为你'
        ];

        return $texts[array_rand($texts)];
    }

    private function generatePenText(): string
    {
        $companies = [
            'Tech Solutions GmbH',
            'Digital Innovations AG',
            '只为你 KG',
            'Future Works GmbH',
            'Creative Minds AG',
            'नवाचार',
            'NextGen Solutions',
            'Digital Pioneers'
        ];

        return $companies[array_rand($companies)];
    }

    private function generateNameplateText(): string
    {
        $firstNames = ['Max', 'Anna', 'Peter', 'Julia', 'Thomas', 'Sarah'];
        $lastNames = ['Müller', 'Schmidt', 'Weber', 'Fischer', 'Wagner'];
        $departments = [
            'Geschäftsführung',
            'वितरण',
            'маркетинг',
            'IT-Abteilung',
            'персонал',
            'Buchhaltung'
        ];

        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $department = $departments[array_rand($departments)];

        return $firstName . ' ' . $lastName . " " . $department;
    }

    private function generateDoorSignText(): string
    {
        $rooms = [
            "Besprechungsraum 1 Max. 8 Personen",
            "Konferenzraum A Max. 12 Personen",
            "Meeting Room Bitte nicht stören",
            "Empfang Öffnungszeiten: Mo-Fr 8-17 Uhr",
            "Pausenraum Bitte sauber halten"
        ];

        return $rooms[array_rand($rooms)];
    }

    private function generateWineText(): string
    {
        $year = rand(2020, 2024);
        $events = [
            "Zur Hochzeit von Anna & Max 14.06.$year",
            "Zum Geburtstag " . rand(1, 28) . "." . rand(1, 12) . ".$year",
            "Firmenjubiläum 25 Jahre $year"
        ];

        return "Jahrgang $year " . $events[array_rand($events)];
    }

    private function generateDogTagText(int $side): string
    {
        $dogNames = ['Bello', 'Luna', 'Max', 'Bella', 'Rocky', 'Lucy'];

        if ($side === 1) {
            $dogName = $dogNames[array_rand($dogNames)];
            $phone = '0' . rand(150, 179) . '-' . rand(1000000, 9999999);
            return $dogName . " - " . $phone;
        }

        return "Wenn gefunden bitte anrufen";
    }

    private function generateGenericText(): string
    {
        $texts = [
            'Test siparişi',
            'Ihr Text hier',
            'ولما كانت',
            'Demo Gravur',
            '有權享有生命'
        ];

        return $texts[array_rand($texts)];
    }

    /**
     * Get a random SVG icon from the user's Image entities
     */
    private function getRandomSvgIcon(User $user): ?string
    {
        try {
            // Get all Image entities for this user
            $images = $this->entityManager->getRepository(Image::class)
                ->findBy(['user' => $user]);

            if (empty($images)) {
                $this->logger->warning('No Image entities found for user', [
                    'user_id' => $user->getUuid()
                ]);
                return null;
            }

            // Select a random image
            $selectedImage = $images[array_rand($images)];

            $this->logger->debug('Selected random SVG icon from user images', [
                'user_id' => $user->getUuid(),
                'selected_image_uuid' => $selectedImage->getUuid(),
                'selected_image_name' => $selectedImage->getName(),
                'available_count' => count($images)
            ]);

            // Return the image name (e.g. "smile")
            return $selectedImage->getName();

        } catch (Exception $e) {
            $this->logger->error('Failed to get random SVG icon from user images', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    private function createDemoTasks(User $user): void
    {
        try {
            $this->logger->info('Starting demo task creation for demo user', [
                'user_id' => $user->getUuid()
            ]);

            // Get all orders for this user (any status)
            $allOrders = $this->entityManager->getRepository(Order::class)
                ->findBy(['User' => $user]);

            $this->logger->info('Found orders for demo user', [
                'user_id' => $user->getUuid(),
                'total_orders' => count($allOrders)
            ]);

            // Get all orders for this user with status ToProcess
            $orders = $this->entityManager->getRepository(Order::class)
                ->findBy([
                    'User' => $user,
                    'status' => OrderStatuses::ToProcess
                ]);

            $this->logger->info('Found orders with ToProcess status for demo user', [
                'user_id' => $user->getUuid(),
                'toprocess_orders' => count($orders)
            ]);

            if (empty($orders)) {
                $this->logger->warning('No orders with ToProcess status found for demo user', [
                    'user_id' => $user->getUuid(),
                    'total_orders' => count($allOrders)
                ]);

                // If we have orders but none with ToProcess status, let's check their statuses
                if (!empty($allOrders)) {
                    foreach ($allOrders as $order) {
                        $this->logger->info('Order status debug', [
                            'user_id' => $user->getUuid(),
                            'order_id' => $order->getOrderId(),
                            'status' => $order->getStatus()->value ?? 'null'
                        ]);
                    }
                }
                return;
            }

            // Get all available grids for this user
            $grids = $this->entityManager->getRepository(Grid::class)
                ->findBy(['user_id' => $user]);

            if (empty($grids)) {
                $this->logger->warning('No grids found for demo user, cannot create tasks', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            $createdTasksCount = 0;
            $processedOrderPositions = 0;

            // Group order positions by product to create meaningful tasks
            $orderPositionsByProduct = [];
            foreach ($orders as $order) {
                foreach ($order->getOrderPositions() as $orderPosition) {
                    // Skip positions that already have a task
                    if ($orderPosition->getTaskId() !== null) {
                        continue;
                    }

                    $product = $orderPosition->getProductId();
                    if ($product) {
                        $productKey = $product->getUuid();
                        if (!isset($orderPositionsByProduct[$productKey])) {
                            $orderPositionsByProduct[$productKey] = [
                                'product' => $product,
                                'positions' => []
                            ];
                        }
                        $orderPositionsByProduct[$productKey]['positions'][] = $orderPosition;
                    }
                }
            }

            // Randomly decide which PRODUCTS get tasks (not individual positions)
            // This ensures product-grid consistency while creating realistic order statuses
            $productKeys = array_keys($orderPositionsByProduct);

            $this->logger->info('Products available for task creation', [
                'user_id' => $user->getUuid(),
                'total_products' => count($productKeys),
                'product_names' => array_map(function ($key) use ($orderPositionsByProduct) {
                    return $orderPositionsByProduct[$key]['product']->getName();
                }, $productKeys)
            ]);

            // Use 80% instead of 60% to create more tasks, but still leave some orders incomplete
            $productsToProcess = array_slice($productKeys, 0, max(1, (int)(count($productKeys) * 0.8)));

            $this->logger->info('Products selected for task creation', [
                'user_id' => $user->getUuid(),
                'selected_products' => count($productsToProcess),
                'selected_product_names' => array_map(function ($key) use ($orderPositionsByProduct) {
                    return $orderPositionsByProduct[$key]['product']->getName();
                }, $productsToProcess)
            ]);

            // Filter to only process selected products
            $filteredOrderPositionsByProduct = [];
            foreach ($productsToProcess as $productKey) {
                $filteredOrderPositionsByProduct[$productKey] = $orderPositionsByProduct[$productKey];
            }
            $orderPositionsByProduct = $filteredOrderPositionsByProduct;

            $this->logger->info('Grouped order positions by product', [
                'user_id' => $user->getUuid(),
                'product_groups' => count($orderPositionsByProduct),
                'products' => array_map(function ($group) {
                    return [
                        'name' => $group['product']->getName(),
                        'type' => $group['product']->getProductType()->value,
                        'positions_count' => count($group['positions'])
                    ];
                }, $orderPositionsByProduct)
            ]);

            // Log all available grids for debugging
            $this->logger->info('Available grids for demo user', [
                'user_id' => $user->getUuid(),
                'grids_count' => count($grids),
                'grids' => array_map(function ($grid) {
                    return [
                        'name' => $grid->getName(),
                        'products_count' => $grid->getProductId()->count(),
                        'product_names' => array_map(function ($product) {
                            return $product->getName();
                        }, $grid->getProductId()->toArray())
                    ];
                }, $grids)
            ]);

            // Create tasks for each product group
            foreach ($orderPositionsByProduct as $productGroup) {
                $product = $productGroup['product'];
                $positions = $productGroup['positions'];

                $this->logger->info('Processing product group for task creation', [
                    'user_id' => $user->getUuid(),
                    'product_name' => $product->getName(),
                    'product_type' => $product->getProductType()->value,
                    'positions_count' => count($positions)
                ]);

                // Find a suitable grid for this product
                $suitableGrid = $this->findSuitableGridForProduct($product, $grids);

                if (!$suitableGrid) {
                    $this->logger->warning('No suitable grid found for product, skipping task creation', [
                        'user_id' => $user->getUuid(),
                        'product_id' => $product->getUuid(),
                        'product_name' => $product->getName(),
                        'product_type' => $product->getProductType()->value,
                        'positions_count' => count($positions),
                        'available_grids' => array_map(function ($grid) {
                            return $grid->getName();
                        }, $grids)
                    ]);
                    continue;
                }

                $this->logger->info('Found suitable grid for product', [
                    'user_id' => $user->getUuid(),
                    'product_name' => $product->getName(),
                    'grid_name' => $suitableGrid->getName(),
                    'grid_products' => array_map(function ($gridProduct) {
                        return $gridProduct->getName();
                    }, $suitableGrid->getProductId()->toArray())
                ]);

                // Calculate maximum positions per task based on grid capacity
                $maxPositionsPerTask = $suitableGrid->getColumnsMax() * $suitableGrid->getRowsMax();

                // Create tasks in batches
                $positionChunks = array_chunk($positions, $maxPositionsPerTask);

                foreach ($positionChunks as $chunkIndex => $positionChunk) {
                    // Re-fetch fresh user entity instead of refresh to avoid "not managed" errors
                    $freshUser = $this->entityManager->find(User::class, $user->getUuid());
                    
                    // Use TaskService to create task with proper order status updates
                    $task = $this->taskService->createTask(
                        $freshUser,
                        $suitableGrid,
                        $positionChunk,
                        TaskStatuses::ToProcess);

                    if ($task === null) {
                        continue;
                    }

                    // Set creation time with some variation (spread over last few days)
                    $daysAgo = rand(0, 7);
                    $hoursAgo = rand(0, 23);
                    $createdAt = new DateTime();
                    $createdAt->modify('-' . $daysAgo . ' days');
                    $createdAt->modify('-' . $hoursAgo . ' hours');

                    $task->setCtime($createdAt);
                    $task->setMtime($createdAt);
                    $this->entityManager->persist($task);
                    $this->entityManager->flush();

                    $processedOrderPositions += count($positionChunk);
                    $createdTasksCount++;

                    $this->logger->info('Created demo task using TaskService', [
                        'user_id' => $user->getUuid(),
                        'task_id' => $task->getUuid(),
                        'grid_name' => $suitableGrid->getName(),
                        'product_name' => $product->getName(),
                        'order_positions_count' => count($positionChunk)
                    ]);
                }
            }

            // Flush all changes first
            $this->entityManager->flush();

            // Randomly set some tasks to different statuses for demo purposes
            if ($createdTasksCount > 0) {
                $this->randomizeTaskStatuses($user);

                // Update order statuses after randomizing task statuses
                $this->updateOrderStatusesAfterTaskRandomization($user);
            }

            // Final flush
            $this->entityManager->flush();

            $this->logger->info('Demo task creation completed successfully', [
                'user_id' => $user->getUuid(),
                'created_tasks' => $createdTasksCount,
                'processed_order_positions' => $processedOrderPositions
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to create demo tasks for demo user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            // Continue silently as demo tasks are not critical
        }
    }

    private function findSuitableGridForProduct(Product $product, array $grids): ?Grid
    {
        // Find the grid that contains this specific product
        foreach ($grids as $grid) {
            if ($grid->getProductId()->contains($product)) {
                return $grid;
            }
        }

        // If no grid contains this product, don't create a task for it
        // This ensures only products with proper grid assignments get tasks
        return null;
    }

    private function randomizeTaskStatuses(User $user): void
    {
        try {
            // Get all tasks for this user
            $tasks = $this->entityManager->getRepository(Task::class)
                ->findBy(['user_id' => $user]);

            if (empty($tasks)) {
                return;
            }

            // Only process 1 task (about 10-15%) to keep most orders in ToProcess status
            $tasksToProcess = array_slice($tasks, 0, max(1, (int)(count($tasks) * 0.15)));

            foreach ($tasksToProcess as $task) {
                $task->setStatus(TaskStatuses::Processed);

                // Set processed date in the past
                $daysAgo = rand(1, 5);
                $processedAt = new DateTime();
                $processedAt->modify('-' . $daysAgo . ' days');
                $task->setProcessedAt($processedAt);
                $task->setMtime($processedAt);

                $this->entityManager->persist($task);
            }

            // Leave the rest as ToProcess (about 85-90%)

        } catch (Exception $e) {
            $this->logger->warning('Failed to randomize task statuses', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage()
            ]);
        }
    }

    private function updateOrderStatusesAfterTaskRandomization(User $user): void
    {
        try {
            // Get all orders for this user
            $orders = $this->entityManager->getRepository(Order::class)
                ->findBy(['User' => $user]);

            foreach ($orders as $order) {
                $this->taskService->updateOrderStatus($order);
            }

            $this->logger->info('Updated order statuses after task randomization', [
                'user_id' => $user->getUuid(),
                'orders_updated' => count($orders)
            ]);

        } catch (Exception $e) {
            $this->logger->warning('Failed to update order statuses after task randomization', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage()
            ]);
        }
    }

    private function createGridsForShopifyProducts(User $user, array $lasers): void
    {
        try {
            $this->logger->info('Starting grid creation for Shopify products for demo user', [
                'user_id' => $user->getUuid()
            ]);

            // Get all Shopify products for this user that have elements
            $shopifyProducts = $this->entityManager->getRepository(Product::class)
                ->findBy([
                    'user_id' => $user,
                    'product_type' => ProductType::EXTERNAL
                ]);

            // Filter products that have elements (configured for engraving)
            $configurableProducts = array_filter($shopifyProducts, function ($product) {
                $elements = $product->getElements();
                return !empty($elements);
            });

            if (empty($configurableProducts)) {
                $this->logger->warning('No configurable Shopify products found for demo user', [
                    'user_id' => $user->getUuid(),
                    'total_shopify_products' => count($shopifyProducts)
                ]);
                return;
            }

            $this->logger->info('Found configurable Shopify products', [
                'user_id' => $user->getUuid(),
                'configurable_products' => count($configurableProducts),
                'product_names' => array_map(function ($product) {
                    return $product->getName();
                }, $configurableProducts)
            ]);

            // Get the first available laser (or create a default one if none exist)
            $laser = !empty($lasers) ? array_values($lasers)[0] : $this->getOrCreateDefaultLaser($user);

            if (!$laser) {
                $this->logger->error('No laser available for grid creation', [
                    'user_id' => $user->getUuid()
                ]);
                return;
            }

            // Group products by similar characteristics for grid creation
            $productGroups = $this->groupShopifyProductsForGrids($configurableProducts);

            $createdGridsCount = 0;

            foreach ($productGroups as $groupName => $products) {
                try {
                    $grid = $this->createGridForProductGroup($user, $laser, $groupName, $products);
                    $this->entityManager->persist($grid);
                    $createdGridsCount++;

                    $this->logger->info('Created grid for Shopify product group', [
                        'user_id' => $user->getUuid(),
                        'grid_name' => $grid->getName(),
                        'group_name' => $groupName,
                        'products_count' => count($products),
                        'product_names' => array_map(function ($product) {
                            return $product->getName();
                        }, $products)
                    ]);

                } catch (Exception $e) {
                    $this->logger->error('Failed to create grid for product group', [
                        'user_id' => $user->getUuid(),
                        'group_name' => $groupName,
                        'error' => $e->getMessage()
                    ]);
                }
            }

            if ($createdGridsCount > 0) {
                $this->entityManager->flush();
            }

            $this->logger->info('Grid creation for Shopify products completed successfully', [
                'user_id' => $user->getUuid(),
                'created_grids' => $createdGridsCount,
                'total_products_assigned' => count($configurableProducts)
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to create grids for Shopify products', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    private function getOrCreateDefaultLaser(User $user): ?Laser
    {
        // Try to find an existing laser for this user
        $existingLaser = $this->entityManager->getRepository(Laser::class)
            ->findOneBy(['user_id' => $user]);

        if ($existingLaser) {
            return $existingLaser;
        }

        // Create a default laser if none exists
        try {
            $laser = new Laser();
            $laser->setUuid($this->uuidService->generateUuid());
            $laser->setUserId($user);
            $laser->setName('Demo Laser');
            $laser->setExportFolder('demo_export');
            $laser->setManufacturer('Generic');
            $laser->setModel('Demo Model');
            $laser->setWorkSurfaceWidth(400.0);
            $laser->setWorkSurfaceHeight(300.0);
            $laser->setIsManualDimensions(true);

            $now = new DateTime();
            $laser->setCtime($now);
            $laser->setMtime($now);

            $this->entityManager->persist($laser);
            $this->entityManager->flush();

            $this->logger->info('Created default laser for demo user', [
                'user_id' => $user->getUuid(),
                'laser_id' => $laser->getUuid()
            ]);

            return $laser;

        } catch (Exception $e) {
            $this->logger->error('Failed to create default laser', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    private function groupShopifyProductsForGrids(array $products): array
    {
        $groups = [];

        foreach ($products as $product) {
            $productName = strtolower($product->getName());

            // Group products by type/category
            if (str_contains($productName, 'keychain') || str_contains($productName, 'schlüssel')) {
                $groupKey = 'keychains';
                $groupName = 'Shopify Keychains Grid';
            } elseif (str_contains($productName, 'pen') || str_contains($productName, 'kugelschreiber')) {
                $groupKey = 'pens';
                $groupName = 'Shopify Pens Grid';
            } elseif (str_contains($productName, 'tag') || str_contains($productName, 'plättchen')) {
                $groupKey = 'tags';
                $groupName = 'Shopify Tags Grid';
            } elseif (str_contains($productName, 'bottle') || str_contains($productName, 'flasche')) {
                $groupKey = 'bottles';
                $groupName = 'Shopify Bottles Grid';
            } else {
                // Generic group for other products
                $groupKey = 'misc';
                $groupName = 'Shopify Misc Products Grid';
            }

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'name' => $groupName,
                    'products' => []
                ];
            }

            $groups[$groupKey]['products'][] = $product;
        }

        // Convert to simple array with group name as key
        $result = [];
        foreach ($groups as $groupKey => $groupData) {
            $result[$groupData['name']] = $groupData['products'];
        }

        return $result;
    }

    private function createGridForProductGroup(User $user, Laser $laser, string $gridName, array $products): Grid
    {
        $grid = new Grid();
        $grid->setUuid($this->uuidService->generateUuid());
        $grid->setUserId($user);
        $grid->setLaserId($laser);
        $grid->setName($gridName);

        // Use laser dimensions for grid work surface
        $workSurfaceWidth = $laser->getWorkSurfaceWidth() ?? 400.0;
        $workSurfaceHeight = $laser->getWorkSurfaceHeight() ?? 300.0;

        $grid->setWorkSurfaceWidth($workSurfaceWidth);
        $grid->setWorkSurfaceHeight($workSurfaceHeight);

        // Calculate optimal grid dimensions based on product sizes
        $avgWidth = 0;
        $avgHeight = 0;
        $productCount = count($products);

        foreach ($products as $product) {
            $avgWidth += $product->getWidth();
            $avgHeight += $product->getHeight();
        }

        if ($productCount > 0) {
            $avgWidth = $avgWidth / $productCount;
            $avgHeight = $avgHeight / $productCount;
        }

        // Calculate grid layout
        $workSurfaceWidth = $laser->getWorkSurfaceWidth();
        $workSurfaceHeight = $laser->getWorkSurfaceHeight();

        // Add margins
        $margin = 5.0;
        $startMargin = 10.0;

        // Calculate how many products fit
        $columnsMax = max(1, (int)(($workSurfaceWidth - 2 * $startMargin) / ($avgWidth + $margin)));
        $rowsMax = max(1, (int)(($workSurfaceHeight - 2 * $startMargin) / ($avgHeight + $margin)));

        // Ensure reasonable limits
        $columnsMax = min($columnsMax, 10);
        $rowsMax = min($rowsMax, 8);

        $grid->setColumnsMax($columnsMax);
        $grid->setRowsMax($rowsMax);
        $grid->setColumnMargin($margin);
        $grid->setRowMargin($margin);
        $grid->setStartMarginTop($startMargin);
        $grid->setStartMarginLeft($startMargin);

        // Set orientation based on product dimensions
        $orientation = ($avgWidth > $avgHeight) ? GridOrientations::Horizontal : GridOrientations::Vertical;
        $grid->setProductOrientation($orientation);

        $now = new DateTime();
        $grid->setCtime($now);
        $grid->setMtime($now);

        // Add all products to the grid
        foreach ($products as $product) {
            $grid->addProductId($product);
        }

        return $grid;
    }

    /**
     * Ensure user has a subscription before creating demo data
     */
    private function ensureUserHasSubscription(User $user): void
    {
        try {
            $this->logger->info('Checking if user has subscription', [
                'user_id' => $user->getUuid(),
                'email' => $user->getEmailAddress()
            ]);

            // First check: Get fresh user data from database to avoid stale cache
            $this->entityManager->refresh($user);
            $subscription = $user->getSubscription();

            if ($subscription) {
                $this->logger->info('User already has subscription', [
                    'user_id' => $user->getUuid(),
                    'subscription_plan' => $subscription->getPlan()->value,
                    'subscription_status' => $subscription->getStatus()->value
                ]);
                return;
            }

            $this->logger->warning('User has no subscription, creating Trial subscription', [
                'user_id' => $user->getUuid(),
                'email' => $user->getEmailAddress()
            ]);

            // Use try-catch specifically for subscription creation to handle duplicate key errors
            try {
                // Create Trial subscription for user without subscription
                $subscription = $this->subscriptionService->createSubscription(
                    $user,
                    SubscriptionPlans::Trial,
                    null // No Stripe customer ID
                );

                $this->logger->info('Created Trial subscription for user', [
                    'user_id' => $user->getUuid(),
                    'subscription_id' => $subscription->getId(),
                    'subscription_plan' => $subscription->getPlan()->value,
                    'subscription_status' => $subscription->getStatus()->value,
                    'period_end' => $subscription->getCurrentPeriodEnd()->format('Y-m-d H:i:s')
                ]);

            } catch (UniqueConstraintViolationException $e) {
                // Handle duplicate key error - another process already created a subscription
                $this->logger->warning('Subscription already exists (race condition detected), refreshing user data', [
                    'user_id' => $user->getUuid(),
                    'error' => $e->getMessage()
                ]);

                // Refresh user data and check again
                $this->entityManager->refresh($user);
                $subscription = $user->getSubscription();

                if ($subscription) {
                    $this->logger->info('Found existing subscription after race condition', [
                        'user_id' => $user->getUuid(),
                        'subscription_plan' => $subscription->getPlan()->value,
                        'subscription_status' => $subscription->getStatus()->value
                    ]);
                } else {
                    $this->logger->error('No subscription found even after race condition handling', [
                        'user_id' => $user->getUuid()
                    ]);
                    throw $e; // Re-throw if we still can't find a subscription
                }
            }

        } catch (Exception $e) {
            $this->logger->error('Failed to ensure user has subscription', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Check if EntityManager is closed and try to recover
            if (!$this->entityManager->isOpen()) {
                $this->logger->error('EntityManager is closed after subscription error', [
                    'user_id' => $user->getUuid()
                ]);
                // Note: In Symfony, we cannot easily reopen a closed EntityManager
                // The calling code should handle this by catching the exception
                throw new RuntimeException('EntityManager closed during subscription creation', 0, $e);
            }

            // Don't throw the exception to avoid breaking the demo data creation process
            // The demo data creation should continue even if subscription creation fails
        }
    }

}
