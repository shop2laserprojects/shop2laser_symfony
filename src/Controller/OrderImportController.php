<?php

namespace App\Controller;

use App\Entity\OrderImportJob;
use App\Message\ProcessJsonOrderImportMessage;
use App\Service\OrderImportService;
use App\Repository\OrderImportJobRepository;
use App\Service\UuidService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/order/import')]
final class OrderImportController extends AbstractController
{
    private TranslatorInterface $translator;
    private MessageBusInterface $messageBus;
    private EntityManagerInterface $entityManager;
    private UuidService $uuidService;
    private OrderImportService $orderImportService;

    public function __construct(
        TranslatorInterface $translator,
        MessageBusInterface $messageBus,
        EntityManagerInterface $entityManager,
        UuidService $uuidService,
        OrderImportService $orderImportService
    ) {
        $this->translator = $translator;
        $this->messageBus = $messageBus;
        $this->entityManager = $entityManager;
        $this->uuidService = $uuidService;
        $this->orderImportService = $orderImportService;
    }

    #[Route(name: 'app_order_import_index', methods: ['GET'])]
    public function index(OrderImportJobRepository $jobRepository): Response
    {
        $user = $this->getUser();

        // Get import-related data - exactly like ProductController
        $hasRunningImport = $jobRepository->hasRunningImportForUser($user);
        $latestImport = $jobRepository->findLatestForUser($user);

        // Process import details for display
        $importDetails = null;
        if ($latestImport && $latestImport->isCompleted()) {
            $importDetails = $this->processImportStatsForDisplay($latestImport->getImportStats());
        }

        return $this->render('order/import/index.html.twig', [
            'has_running_import' => $hasRunningImport,
            'latest_import' => $latestImport,
            'import_details' => $importDetails,
        ]);
    }

    #[Route('/template/{language}', name: 'app_order_import_template', methods: ['GET'], requirements: ['language' => 'de|en|es'])]
    public function downloadTemplate(string $language): Response
    {
        // Generate minimal JSON template - only fields that are actually imported
        // No email (not stored), no channel/status (set by system), no price/title (from product)
        $templates = [
            'de' => [
                'orders' => [
                    [
                        'external_id' => '230',
                        'order_number' => '230',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'Max',
                            'lastname' => 'Mustermann'
                        ],
                        'positions' => [
                            [
                                'sku' => 'kugelschreiber-123',  // Option 1: Use SKU for product identification
                                'external_reference' => 'line_item_230_1',
                                'elements' => [
                                    [
                                        'type' => 'text_with_image',
                                        'text' => 'Max Mustermann',
                                        'font' => 'IconBit'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '231',
                        'order_number' => '231',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'Maria',
                            'lastname' => 'Schmidt'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-einseitig',
                                'elements' => [
                                    [
                                        'type' => 'text',
                                        'text' => 'Anna Schmidt',
                                        'font' => 'Go Noto Kurrent-Regular',
                                        'alignment' => 'center'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '232',
                        'order_number' => '232',
                        'channel' => 'amazon',
                        'customer' => [
                            'firstname' => 'Martin',
                            'lastname' => 'Meier'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-4seitig',
                                'external_reference' => 'line_item_232_1',
                                'elements' => [
                                    [
                                        'type' => 'image',
                                        'icon' => 'heart_icon',
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '233',
                        'order_number' => '233',
                        'channel' => 'webshop',
                        'customer' => [
                            'firstname' => 'Klaus',
                            'lastname' => 'Müller'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-4seitig',
                                'external_reference' => 'line_item_233_1',
                                'elements' => [
                                    [
                                        'type' => 'image',
                                        'svgcode' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 2L3.09 8.26L4 21L12 17L20 21L20.91 8.26L12 2Z" fill="currentColor"/></svg>',
                                        'alignment' => 'center'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '234',
                        'order_number' => '234',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'Laura',
                            'lastname' => 'Wagner'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-einseitig',
                                'external_reference' => 'line_item_234_1',
                                'elements' => [
                                    [
                                        'type' => 'slot',
                                        'slot_number' => 1
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '235',
                        'order_number' => '235',
                        'channel' => 'amazon',
                        'customer' => [
                            'firstname' => 'Thomas',
                            'lastname' => 'Becker'
                        ],
                        'positions' => [
                            [
                                'sku' => 'kugelschreiber-123',
                                'external_reference' => 'line_item_235_1',
                                'elements' => [
                                    [
                                        'type' => 'amazon_svg',
                                        'svg_content' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 50"><path d="M10 10 L90 10 L90 40 L10 40 Z"/></svg>',
                                        'svg_filename' => 'custom_design.svg',
                                        'padding_percent' => 5.0,
                                        'color' => '00'
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ],
            'en' => [
                'orders' => [
                    [
                        'external_id' => '4100',
                        'order_number' => '4100',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'John',
                            'lastname' => 'Smith'
                        ],
                        'positions' => [
                            [
                                'sku' => 'kugelschreiber-123',
                                'external_reference' => 'line_item_4100_1',
                                'elements' => [
                                    [
                                        'type' => 'text_with_image',
                                        'text' => 'John Smith',
                                        'font' => 'Oi',
                                        'alignment' => 'center'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'order_number' => '444',
                        'customer' => [
                            'firstname' => 'Alice',
                            'lastname' => 'Johnson'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-einseitig',
                                'elements' => [
                                    [
                                        'type' => 'text',
                                        'text' => 'Alice Johnson',
                                        'font' => 'Go Noto Kurrent-Regular'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '4002',
                        'order_number' => '4002',
                        'channel' => 'amazon',
                        'customer' => [
                            'firstname' => 'Robert',
                            'lastname' => 'Brown'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-4seitig',
                                'external_reference' => 'line_item_232_1',
                                'elements' => [
                                    [
                                        'type' => 'image',
                                        'icon' => 'heart_icon',
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '4003',
                        'order_number' => '4003',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'Sarah',
                            'lastname' => 'Wilson'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-4seitig',
                                'external_reference' => 'line_item_4003_1',
                                'elements' => [
                                    [
                                        'type' => 'image',
                                        'svgcode' => '<svg width="28" height="28" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="14" cy="14" r="10" stroke="currentColor" stroke-width="2" fill="none"/><path d="M14 8L18 12L14 16L10 12L14 8Z" fill="currentColor"/></svg>',
                                        'alignment' => 'center'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '4004',
                        'order_number' => '4004',
                        'channel' => 'etsy',
                        'customer' => [
                            'firstname' => 'Emily',
                            'lastname' => 'Davis'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-einseitig',
                                'external_reference' => 'line_item_4004_1',
                                'elements' => [
                                    [
                                        'type' => 'slot',
                                        'slot_number' => 1
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '4005',
                        'order_number' => '4005',
                        'channel' => 'amazon',
                        'customer' => [
                            'firstname' => 'Michael',
                            'lastname' => 'Taylor'
                        ],
                        'positions' => [
                            [
                                'sku' => 'kugelschreiber-123',
                                'external_reference' => 'line_item_4005_1',
                                'elements' => [
                                    [
                                        'type' => 'amazon_svg',
                                        'svg_content' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 50"><path d="M10 10 L90 10 L90 40 L10 40 Z"/></svg>',
                                        'svg_filename' => 'custom_design.svg',
                                        'padding_percent' => 5.0,
                                        'color' => '00'
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ],
            'es' => [
                'orders' => [
                    [
                        'external_id' => '5001',
                        'order_number' => '5001',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'José',
                            'lastname' => 'García'
                        ],
                        'positions' => [
                            [
                                'sku' => 'kugelschreiber-123',
                                'external_reference' => 'line_item_5001_1',
                                'elements' => [
                                    [
                                        'type' => 'text',
                                        'text' => 'María José',
                                        'font' => 'Go Noto Kurrent-Regular'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '5002',
                        'order_number' => '5002',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'Esperanza',
                            'lastname' => 'Martínez'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-einseitig',
                                'elements' => [
                                    [
                                        'type' => 'text',
                                        'text' => 'Esperanza Martínez',
                                        'font' => 'IconBit',
                                        'alignment' => 'center'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '5003',
                        'order_number' => '5003',
                        'channel' => 'amazon',
                        'customer' => [
                            'firstname' => 'Montañez',
                            'lastname' => 'Peña'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-4seitig',
                                'external_reference' => 'line_item_232_1',
                                'elements' => [
                                    [
                                        'type' => 'image',
                                        'icon' => 'heart_icon'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '5004',
                        'order_number' => '5004',
                        'channel' => 'etsy',
                        'customer' => [
                            'firstname' => 'Carlos',
                            'lastname' => 'Rodriguez'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-4seitig',
                                'external_reference' => 'line_item_5004_1',
                                'elements' => [
                                    [
                                        'type' => 'image',
                                        'svgcode' => '<svg width="26" height="26" viewBox="0 0 26 26" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="3" width="20" height="20" rx="4" stroke="currentColor" stroke-width="2" fill="none"/><path d="M13 9L17 13L13 17L9 13L13 9Z" fill="currentColor"/></svg>',
                                        'alignment' => 'center'
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '5005',
                        'order_number' => '5005',
                        'channel' => 'shopify',
                        'customer' => [
                            'firstname' => 'Ana',
                            'lastname' => 'López'
                        ],
                        'positions' => [
                            [
                                'sku' => 'schlüsselanhänger-einseitig',
                                'external_reference' => 'line_item_5005_1',
                                'elements' => [
                                    [
                                        'type' => 'slot',
                                        'slot_number' => 1
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'external_id' => '5006',
                        'order_number' => '5006',
                        'channel' => 'amazon',
                        'customer' => [
                            'firstname' => 'Francisco',
                            'lastname' => 'Hernández'
                        ],
                        'positions' => [
                            [
                                'sku' => 'kugelschreiber-123',
                                'external_reference' => 'line_item_5006_1',
                                'elements' => [
                                    [
                                        'type' => 'amazon_svg',
                                        'svg_content' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 50"><path d="M10 10 L90 10 L90 40 L10 40 Z"/></svg>',
                                        'svg_filename' => 'custom_design.svg',
                                        'padding_percent' => 5.0,
                                        'color' => '00'
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $template = $templates[$language] ?? $templates['en'];

        $response = new Response(
            json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            200,
            [
                'Content-Type' => 'application/json',
                'Content-Disposition' => 'attachment; filename="order_import_' . $language . '.json"'
            ]
        );

        return $response;
    }

    #[Route('/upload', name: 'app_order_import_upload', methods: ['POST'])]
    public function upload(Request $request): Response
    {
        $file = $request->files->get('json_file');
        $strategy = $request->request->get('import_strategy', 'replace');

        if (!$file) {
            return $this->json(['error' => 'No file uploaded'], 400);
        }

        if ($file->getClientOriginalExtension() !== 'json') {
            return $this->json(['error' => 'Only JSON files are allowed'], 400);
        }

        $user = $this->getUser();

        // Check if user already has a running import
        $repository = $this->entityManager->getRepository(OrderImportJob::class);
        if ($repository->hasRunningImportForUser($user)) {
            return $this->json([
                'error' => $this->translator->trans('error.import_already_running', [], 'order_import')
            ], 400);
        }

        try {
            // Save uploaded file temporarily
            $uploadDir = $this->getParameter('kernel.project_dir') . '/var/uploads';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $filename = uniqid() . '.json';
            $filepath = $uploadDir . '/' . $filename;
            $file->move($uploadDir, $filename);

            // Create import job
            $job = new OrderImportJob();
            $job->setUuid($this->uuidService->generateUuid());
            $job->setUser($user);
            $job->setFilename($file->getClientOriginalName());
            $job->setImportStrategy($strategy);
            $job->setStatus(OrderImportJob::STATUS_PENDING);

            $this->entityManager->persist($job);
            $this->entityManager->flush();

            // Read and parse JSON file
            $jsonContent = file_get_contents($filepath);
            $jsonData = json_decode($jsonContent, true);

            if (!$jsonData) {
                throw new \InvalidArgumentException('Invalid JSON file');
            }

            // Dispatch JSON import message to queue with job UUID
            $message = new ProcessJsonOrderImportMessage(
                $jsonData,
                $user->getUuid(),
                'json_import',  // Changed from 'file-upload' to 'json_import' 
                ['strategy' => $strategy],
                $job->getUuid()
            );

            $this->messageBus->dispatch($message);

            return $this->json([
                'status' => 'success',
                'message' => 'JSON import started',
                'jobId' => $job->getUuid()
            ]);
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], 500);
        }
    }

    #[Route('/status/{jobId}', name: 'app_order_import_status', methods: ['GET'])]
    public function getImportStatus(
        string $jobId,
        OrderImportJobRepository $jobRepository
    ): Response {
        $job = $jobRepository->find($jobId);
        if (!$job || $job->getUser() !== $this->getUser()) {
            return $this->json(['error' => $this->translator->trans('error.job_not_found', [], 'order_import')], 404);
        }

        $data = [
            'status' => $job->getStatus(),
            'filename' => $job->getFilename(),
            'importStrategy' => $job->getImportStrategy(),
            'createdAt' => $job->getCreatedAt()?->format('Y-m-d H:i:s'),
            'startedAt' => $job->getStartedAt()?->format('Y-m-d H:i:s'),
            'completedAt' => $job->getCompletedAt()?->format('Y-m-d H:i:s'),
            'errorMessage' => $job->getErrorMessage(),
            'importStats' => $job->getImportStats()
        ];

        return $this->json($data);
    }

    /**
     * Process import stats for display in templates
     */
    private function processImportStatsForDisplay(array $importStats): array
    {
        $source = $importStats['source'] ?? 'unknown';

        // Map source to channel name for display
        $channelDisplayNames = [
            'shopify_demo' => 'Shopify',
            'shopify' => 'Shopify',
            'amazon_demo' => 'Amazon',
            'amazon' => 'Amazon',
            'etsy_demo' => 'Etsy',
            'etsy' => 'Etsy',
            'ebay_demo' => 'eBay',
            'ebay' => 'eBay',
            'jtl_demo' => 'JTL',
            'jtl' => 'JTL',
            'sap_demo' => 'SAP',
            'sap' => 'SAP',
            'billbee_demo' => 'Billbee',
            'billbee' => 'Billbee',
            'shopware_demo' => 'Shopware',
            'shopware' => 'Shopware',
            'woocommerce_demo' => 'WooCommerce',
            'woocommerce' => 'WooCommerce',
        ];

        $channelName = $channelDisplayNames[$source] ?? ucfirst($source);

        // Extract stats
        $imported = $importStats['orders_imported'] ?? 0;
        $updated = $importStats['orders_updated'] ?? 0;
        $skipped = $importStats['orders_skipped'] ?? 0;
        $errors = $importStats['errors'] ?? 0;
        $totalProcessed = $importStats['orders_processed'] ?? 0;
        $positionsCreated = $importStats['positions_created'] ?? 0;

        // Create summary message
        $messageParts = [];
        if ($imported > 0) {
            $messageParts[] = "{$imported} " . $this->translator->trans(
                    'order_import.results.orders_created',
                    [],
                    'order_import'
                );
        }
        if ($updated > 0) {
            $messageParts[] = "{$updated} " . $this->translator->trans(
                    'order_import.results.orders_updated',
                    [],
                    'order_import'
                );
        }
        if ($skipped > 0) {
            $messageParts[] = "{$skipped} " . $this->translator->trans(
                    'order_import.results.orders_skipped',
                    [],
                    'order_import'
                );
        }
        if ($errors > 0) {
            $messageParts[] = "{$errors} " . $this->translator->trans(
                    'order_import.results.errors',
                    [],
                    'order_import'
                );
        }

        $summaryMessage = empty($messageParts)
            ? $this->translator->trans('order_import.status.no_changes', [], 'order_import')
            : implode(', ', $messageParts);

        return [
            'source' => $source,
            'channel_name' => $channelName,
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
            'total_processed' => $totalProcessed,
            'positions_created' => $positionsCreated,
            'summary_message' => $summaryMessage,
            'error_details' => $importStats['error_details'] ?? [],
        ];
    }
}
