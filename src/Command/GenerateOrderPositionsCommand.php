<?php

namespace App\Command;

use App\Config\ProductElementTypes;
use App\Entity\OrderPosition;
use App\Repository\ImageRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\UserRepository;
use App\Service\ColorService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:generate-order-positions',
    description: 'Generate random order positions for existing orders',
)]
class GenerateOrderPositionsCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private OrderRepository $orderRepository;
    private ProductRepository $productRepository;
    private UserRepository $userRepository;
    private ImageRepository $imageRepository;

    // Available fonts based on the assets/fonts directory
    private const AVAILABLE_FONTS = [
        'AbrilFatface-Regular',
        'Arial',
        'BebasNeue-Regular',
        'Geist-Regular',
        'Pacifico-Regular',
        'PlayfairDisplay-VariableFont_wght',
        'PoiretOne-Regular',
        'ShadowsIntoLightTwo-Regular',
    ];

    // Sample texts for random text generation
    private const SAMPLE_TEXTS = [
        'Happy Birthday!',
        'Congratulations!',
        'Best Wishes',
        'Thank You',
        'Welcome Home',
        'Just Married',
        'Happy Anniversary',
        'Merry Christmas',
        'Happy New Year',
        'You Did It!',
        'Good Luck',
        'Thinking of You',
        'Get Well Soon',
        'With Love',
        'Custom Text',
        'Special Occasion',
        'Family Name',
        'Established 2025',
        'Home Sweet Home',
        'Dream Big',
    ];

    private ColorService $colorService;

    public function __construct(
        EntityManagerInterface $entityManager,
        OrderRepository $orderRepository,
        ProductRepository $productRepository,
        UserRepository $userRepository,
        ImageRepository $imageRepository,
        ColorService $colorService
    ) {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->orderRepository = $orderRepository;
        $this->productRepository = $productRepository;
        $this->userRepository = $userRepository;
        $this->imageRepository = $imageRepository;
        $this->colorService = $colorService;
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'count',
                'c',
                InputOption::VALUE_OPTIONAL,
                'Number of order positions to generate per order',
                3
            )
            ->addOption(
                'order-id',
                'o',
                InputOption::VALUE_OPTIONAL,
                'Specific order ID to add positions to (default: all orders)'
            )
            ->addOption(
                'user-email',
                'u',
                InputOption::VALUE_OPTIONAL,
                'Email of the user who owns the orders',
                'info@example.com'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = (int)$input->getOption('count');
        $orderId = $input->getOption('order-id');
        $userEmail = $input->getOption('user-email');

        $io->title('Generating Random Order Positions');
        $io->section('Configuration');
        $io->listing([
            "Positions per order: {$count}",
            "Order ID: " . ($orderId ?: 'All orders'),
            "User email: {$userEmail}"
        ]);

        // Find the user
        $user = $this->userRepository->findOneBy(['emailAddress' => $userEmail]);
        if (!$user) {
            $io->error("User not found with email: {$userEmail}");
            return Command::FAILURE;
        }
        $io->success("Found user: {$user->getEmailAddress()} (ID: {$user->getUuid()})");

        // Get orders
        $orders = [];
        if ($orderId) {
            $order = $this->orderRepository->find($orderId);
            if (!$order) {
                $io->error("Order not found with ID: {$orderId}");
                return Command::FAILURE;
            }
            $orders[] = $order;
        } else {
            $orders = $this->orderRepository->findBy(['User' => $user]);
        }

        if (empty($orders)) {
            $io->error("No orders found for the specified criteria");
            return Command::FAILURE;
        }
        $io->success("Found " . count($orders) . " orders");

        // Get products
        $products = $this->productRepository->findBy(['user_id' => $user]);
        if (empty($products)) {
            $io->error("No products found for user");
            return Command::FAILURE;
        }
        $io->success("Found " . count($products) . " products");

        // Get images
        $images = $this->imageRepository->findBy(['user' => $user]);
        $io->success("Found " . count($images) . " images");

        // Start a transaction
        $this->entityManager->beginTransaction();

        try {
            $totalPositionsCreated = 0;

            foreach ($orders as $order) {
                $io->section("Processing Order #{$order->getUuid()} ({$order->getOrderId()})");

                for ($i = 0; $i < $count; $i++) {
                    // Select a random product
                    $product = $products[array_rand($products)];

                    // Create new OrderPosition
                    $position = new OrderPosition();
                    $position->setOrderId($order);
                    $position->setUserId($user);
                    $position->setProductId($product);

                    // Generate random elements based on product type
                    $elements = $this->generateRandomElements($product, $images);
                    $position->setElements($elements);

                    // Note: Legacy fields (text, color, font, size) have been removed
                    // All data is now stored in the elements array only

                    // Set timestamps
                    $now = new DateTime();
                    $position->setCtime($now);
                    $position->setMtime($now);

                    // Persist the position
                    $this->entityManager->persist($position);
                    $totalPositionsCreated++;

                    $io->writeln("Created position #{$i} for order #{$order->getUuid()} with product '{$product->getName()}'");
                }
            }

            // Flush all changes to the database
            $this->entityManager->flush();
            $this->entityManager->commit();

            $io->success("Successfully created {$totalPositionsCreated} order positions");
        } catch (Exception $e) {
            // Roll back the transaction on error
            $this->entityManager->rollback();
            $io->error("Error creating order positions: " . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * Generate random elements for an order position based on the product
     */
    private function generateRandomElements($product, array $images): array
    {
        $elements = [];
        $productElements = $product->getElements() ?: [];

        // If the product has predefined elements, use them as a template
        if (!empty($productElements)) {
            foreach ($productElements as $productElement) {
                $element = [
                    'id' => uniqid('el_', true),
                    'type' => $productElement['type'],
                    'color' => $this->getRandomColor(),
                    'top' => $productElement['top'] ?? 0,
                    'border_distance' => $productElement['border_distance'] ?? 0,
                    'side' => $productElement['side'] ?? 1,
                ];

                // Add type-specific properties
                if ($element['type'] === ProductElementTypes::Text->value) {
                    $element['text'] = $this->getRandomText();
                    $element['font'] = $this->getRandomFont();
                    $element['font_size'] = rand(12, 36);
                    $element['alignment'] = ['left', 'center', 'right'][array_rand(['left', 'center', 'right'])];
                    $element['width'] = $productElement['width'] ?? null;
                    $element['height'] = $productElement['height'] ?? null;
                    $element['max_chars'] = $productElement['max_chars'] ?? null;
                }

                if ($element['type'] === ProductElementTypes::Image->value ||
                    $element['type'] === ProductElementTypes::TextWithImage->value) {
                    // Add image if available
                    if (!empty($images)) {
                        $randomImage = $images[array_rand($images)];
                        $element['image_id'] = $randomImage->getUuid();
                        $element['image_filename'] = $randomImage->getFilename();
                    }

                    $element['width'] = $productElement['width'] ?? null;
                    $element['height'] = $productElement['height'] ?? null;

                    // Add text properties if it's a TextWithImage
                    if ($element['type'] === ProductElementTypes::TextWithImage->value) {
                        $element['text'] = $this->getRandomText();
                        $element['font'] = $this->getRandomFont();
                        $element['font_size'] = rand(12, 36);
                        $element['alignment'] = ['left', 'center', 'right'][array_rand(['left', 'center', 'right'])];
                        $element['max_chars'] = $productElement['max_chars'] ?? null;
                    }
                }

                $elements[] = $element;
            }
        } else {
            // Create random elements if the product doesn't have predefined elements
            $numElements = rand(1, 3);

            for ($i = 0; $i < $numElements; $i++) {
                // Randomly choose element type
                $elementTypes = [
                    ProductElementTypes::Text->value,
                    ProductElementTypes::Image->value,
                    ProductElementTypes::TextWithImage->value
                ];
                $type = $elementTypes[array_rand($elementTypes)];

                $element = [
                    'id' => uniqid('el_', true),
                    'type' => $type,
                    'color' => $this->getRandomColor(),
                    'top' => rand(0, 100),
                    'border_distance' => rand(0, 20),
                    'side' => 1,
                ];

                // Add type-specific properties
                if ($type === ProductElementTypes::Text->value ||
                    $type === ProductElementTypes::TextWithImage->value) {
                    $element['text'] = $this->getRandomText();
                    $element['font'] = $this->getRandomFont();
                    $element['font_size'] = rand(12, 36);
                    $element['alignment'] = ['left', 'center', 'right'][array_rand(['left', 'center', 'right'])];
                    $element['width'] = rand(100, 300);
                    $element['height'] = rand(30, 100);
                    $element['max_chars'] = rand(20, 100);
                }

                if ($type === ProductElementTypes::Image->value ||
                    $type === ProductElementTypes::TextWithImage->value) {
                    // Add image if available
                    if (!empty($images)) {
                        $randomImage = $images[array_rand($images)];
                        $element['image_id'] = $randomImage->getUuid();
                        $element['image_filename'] = $randomImage->getFilename();
                    }

                    $element['width'] = rand(100, 300);
                    $element['height'] = rand(100, 300);
                }

                $elements[] = $element;
            }
        }

        return $elements;
    }

    /**
     * Get a random color from the available colors
     */
    private function getRandomColor(): string
    {
        // Get colors for any existing user (fallback)
        $users = $this->userRepository->findBy([], null, 1);
        $user = $users[0] ?? null;

        if (!$user) {
            // Fallback to default black if no user exists
            return '00';
        }

        $colors = $this->colorService->getAccessibleColors($user);
        $colorCodes = array_map(fn($color) => $color->getCode(), $colors);

        return !empty($colorCodes) ? $colorCodes[array_rand($colorCodes)] : '00';
    }

    /**
     * Get a random font from the available fonts
     */
    private function getRandomFont(): string
    {
        return self::AVAILABLE_FONTS[array_rand(self::AVAILABLE_FONTS)];
    }

    /**
     * Get a random text from the sample texts
     */
    private function getRandomText(): string
    {
        return self::SAMPLE_TEXTS[array_rand(self::SAMPLE_TEXTS)];
    }
}
