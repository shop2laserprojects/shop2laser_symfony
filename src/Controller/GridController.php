<?php

namespace App\Controller;

use App\Attribute\RequiresFeatureAccess;
use App\Config\OrderStatuses;
use App\Config\SvgMode;
use App\Config\TaskStatuses;
use App\Entity\Grid;
use App\Entity\Image;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Entity\Task;
use App\Entity\User;
use App\Form\GridType;
use App\Repository\ProductRepository;
use App\Service\DemoDataService;
use App\Service\DocumentGenerationService;
use App\Service\GridService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/grid')]
final class GridController extends AbstractController
{
    private GridService $gridService;
    private TranslatorInterface $translator;
    private DemoDataService $demoDataService;

    public function __construct(
        GridService $gridService,
        TranslatorInterface $translator,
        DemoDataService $demoDataService
    ) {
        $this->gridService = $gridService;
        $this->translator = $translator;
        $this->demoDataService = $demoDataService;
    }

    #[Route(name: 'app_grid_index', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);

        // Validate limit to prevent abuse
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }

        $offset = ($page - 1) * $limit;

        $queryBuilder = $entityManager->createQueryBuilder()
            ->select('g')
            ->from('App\\Entity\\Grid', 'g')
            ->leftJoin('g.laser_id', 'l')
            ->leftJoin('g.product_id', 'p')
            ->where('g.user_id = :user')
            ->setParameter('user', $this->getUser());

        if ($search = $request->query->get('search')) {
            $queryBuilder->andWhere('g.name LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Handle sorting
        $sortBy = $request->query->get('sort_by', 'name');
        $sortDirection = $request->query->get('sort_direction', 'asc');

        // Validate sort direction
        $sortDirection = in_array(strtolower($sortDirection), ['asc', 'desc']) ? strtolower($sortDirection) : 'asc';

        // Map sort fields to actual database columns
        $sortFieldMap = [
            'name' => 'g.name',
            'laser' => 'l.name',
            'products' => 'p.name',
            'ctime' => 'g.ctime',
            'mtime' => 'g.mtime'
        ];

        $sortField = $sortFieldMap[$sortBy] ?? 'g.name';
        $queryBuilder->orderBy($sortField, $sortDirection);

        // Get total count for pagination
        $totalItems = (clone $queryBuilder)
            ->select('COUNT(g.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        // Get paginated results
        $grids = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $totalPages = ceil($totalItems / $limit);

        // Calculate pagination range
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        return $this->render('grid/index.html.twig', [
            'grids' => $grids,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'limit' => $limit,
            'allowed_limits' => $allowedLimits,
            'pagination_range' => $paginationRange,
            'start_item' => $offset + 1,
            'end_item' => min($offset + $limit, $totalItems),
        ]);
    }

    private function calculatePaginationRange(int $currentPage, int $totalPages): array
    {
        $range = [];
        $delta = 2; // Number of pages to show on each side of current page

        // Always show first page
        if ($totalPages > 0) {
            $range[] = 1;
        }

        // Calculate start and end of middle range
        $start = max(2, $currentPage - $delta);
        $end = min($totalPages - 1, $currentPage + $delta);

        // Add ellipsis after first page if needed
        if ($start > 2) {
            $range[] = '...';
        }

        // Add middle range
        for ($i = $start; $i <= $end; $i++) {
            if ($i > 1 && $i < $totalPages) {
                $range[] = $i;
            }
        }

        // Add ellipsis before last page if needed
        if ($end < $totalPages - 1) {
            $range[] = '...';
        }

        // Always show last page (if different from first)
        if ($totalPages > 1) {
            $range[] = $totalPages;
        }

        return $range;
    }

    #[Route('/new', name: 'app_grid_new', methods: ['GET', 'POST'])]
    #[RequiresFeatureAccess('grids')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $grid = new Grid();
        $grid->setUserId($this->getUser());

        $form = $this->createForm(GridType::class, $grid);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($grid);
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.grid_saved_successfully', [], 'grid'));
            return $this->redirectToRoute('app_grid_edit', ['id' => $grid->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('grid/new.html.twig', [
            'grid' => $grid,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_grid_show', methods: ['GET'])]
    public function show(Grid $grid): Response
    {
        return $this->render('grid/show.html.twig', [
            'grid' => $grid,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_grid_edit', methods: ['GET', 'POST'])]
    #[RequiresFeatureAccess('grids')]
    public function edit(Request $request, Grid $grid, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(GridType::class, $grid);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.grid_saved_successfully', [], 'grid'));
            return $this->redirectToRoute('app_grid_edit', ['id' => $grid->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('grid/edit.html.twig', [
            'grid' => $grid,
            'form' => $form,
        ]);
    }

    #[Route('/products/select', name: 'app_products_select', methods: ['GET'])]
    public function selectProducts(Request $request, ProductRepository $productRepository): JsonResponse
    {
        $search = $request->query->get('search', '');
        $page = max(1, (int)$request->query->get('page', 1));
        $limit = 10; // Items per page

        // If specific IDs are requested (for selected products display)
        if ($request->query->has('ids')) {
            $ids = json_decode($request->query->get('ids'), true);
            if (!empty($ids)) {
                $products = $productRepository->findBy(['uuid' => $ids]);
                return $this->json([
                    'products' => array_map(fn(Product $product) => [
                        'id' => $product->getUuid(),
                        'name' => $product->getName(),
                        'width' => $product->getWidth(),
                        'height' => $product->getHeight(),
                    ], $products)
                ]);
            }
        }

        // Build query
        $qb = $productRepository->createQueryBuilder('p')
            ->where('p.user_id = :user')
            ->setParameter('user', $this->getUser());

        // Add search condition if search term is provided
        if (!empty($search)) {
            $qb->andWhere('p.name LIKE :search OR p.uuid LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Get total count for pagination
        $totalQb = clone $qb;
        $total = $totalQb->select('COUNT(p.uuid)')->getQuery()->getSingleScalarResult();

        // Add pagination
        $qb->setMaxResults($limit)
            ->setFirstResult(($page - 1) * $limit)
            ->orderBy('p.name', 'ASC');

        $products = $qb->getQuery()->getResult();

        // Calculate pagination data
        $totalPages = ceil($total / $limit);

        return $this->json([
            'products' => array_map(fn(Product $product) => [
                'id' => $product->getUuid(),
                'name' => $product->getName(),
                'width' => $product->getWidth(),
                'height' => $product->getHeight(),
            ], $products),
            'pagination' => [
                'currentPage' => $page,
                'totalPages' => $totalPages,
                'limit' => $limit
            ],
            'total' => $total
        ]);
    }

    #[Route('/{id}/products', name: 'app_grid_products', methods: ['GET'])]
    public function getProducts(Request $request, Grid $grid, ProductRepository $productRepository): JsonResponse
    {
        $search = $request->query->get('search', '');
        $page = max(1, (int)$request->query->get('page', 1));
        $limit = 10; // Items per page

        // If specific IDs are requested (for selected products display)
        if ($request->query->has('ids')) {
            $ids = json_decode($request->query->get('ids'), true);
            if (!empty($ids)) {
                $products = $productRepository->findBy(['uuid' => $ids]);
                return $this->json([
                    'products' => array_map(fn(Product $product) => [
                        'id' => $product->getUuid(),
                        'name' => $product->getName(),
                        'width' => $product->getWidth(),
                        'height' => $product->getHeight(),
                    ], $products)
                ]);
            }
        }

        // Build query
        $qb = $productRepository->createQueryBuilder('p')
            ->where('p.user_id = :user')
            ->setParameter('user', $this->getUser());

        // Add size filter if provided (for consistent product sizes)
        if ($request->query->has('filterWidth') && $request->query->has('filterHeight')) {
            $filterWidth = (float)$request->query->get('filterWidth');
            $filterHeight = (float)$request->query->get('filterHeight');

            if ($filterWidth > 0 && $filterHeight > 0) {
                $qb->andWhere('p.width = :filterWidth AND p.height = :filterHeight')
                    ->setParameter('filterWidth', $filterWidth)
                    ->setParameter('filterHeight', $filterHeight);
            }
        }

        // Add search condition if search term is provided
        if (!empty($search)) {
            $qb->andWhere('p.name LIKE :search OR p.uuid LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Get total count for pagination
        $totalQb = clone $qb;
        $total = $totalQb->select('COUNT(p.uuid)')->getQuery()->getSingleScalarResult();

        // Add pagination
        $qb->setMaxResults($limit)
            ->setFirstResult(($page - 1) * $limit)
            ->orderBy('p.name', 'ASC');

        $products = $qb->getQuery()->getResult();

        // Calculate pagination data
        $totalPages = ceil($total / $limit);

        return $this->json([
            'products' => array_map(fn(Product $product) => [
                'id' => $product->getUuid(),
                'name' => $product->getName(),
                'width' => $product->getWidth(),
                'height' => $product->getHeight(),
            ], $products),
            'pagination' => [
                'currentPage' => $page,
                'totalPages' => $totalPages,
                'limit' => $limit
            ],
            'total' => $total
        ]);
    }

    #[Route('/{id}/calculate-max-grid', name: 'app_grid_calculate_max', methods: ['POST'])]
    public function calculateMaxGrid(Request $request, Grid $grid): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        $workSurfaceWidth = (float)($data['workSurfaceWidth'] ?? $grid->getWorkSurfaceWidth() ?? 0);
        $workSurfaceHeight = (float)($data['workSurfaceHeight'] ?? $grid->getWorkSurfaceHeight() ?? 0);
        $startMarginTop = (float)($data['startMarginTop'] ?? $grid->getStartMarginTop() ?? 0);
        $startMarginLeft = (float)($data['startMarginLeft'] ?? $grid->getStartMarginLeft() ?? 0);
        $columnMargin = (float)($data['columnMargin'] ?? $grid->getColumnMargin() ?? 0);
        $rowMargin = (float)($data['rowMargin'] ?? $grid->getRowMargin() ?? 0);
        $productWidth = (float)($data['productWidth'] ?? 0);
        $productHeight = (float)($data['productHeight'] ?? 0);

        if ($productWidth <= 0 || $productHeight <= 0) {
            return $this->json([
                'maxColumns' => 0,
                'maxRows' => 0,
                'totalProducts' => 0,
                'error' => 'Ungültige Produktabmessungen'
            ]);
        }

        // Sicherheitspuffer für präzise Berechnungen
        $safetyBuffer = 3.0; // 3mm Sicherheitspuffer

        // Berechne maximale Spalten (mit symmetrischen Rändern und Sicherheitspuffer)
        $availableWidth = $workSurfaceWidth - ($startMarginLeft * 2) - $safetyBuffer;
        $maxColumns = 0;
        if ($availableWidth >= $productWidth) {
            $maxColumns = floor(($availableWidth + $columnMargin) / ($productWidth + $columnMargin));
        }

        // Berechne maximale Zeilen (mit symmetrischen Rändern und Sicherheitspuffer)
        $availableHeight = $workSurfaceHeight - ($startMarginTop * 2) - $safetyBuffer;
        $maxRows = 0;
        if ($availableHeight >= $productHeight) {
            $maxRows = floor(($availableHeight + $rowMargin) / ($productHeight + $rowMargin));
        }

        $totalProducts = $maxColumns * $maxRows;

        return $this->json([
            'maxColumns' => $maxColumns,
            'maxRows' => $maxRows,
            'totalProducts' => $totalProducts
        ]);
    }

    #[Route('/{id}/generate-svg', name: 'app_grid_generate_svg', methods: ['POST'])]
    public function generateSvg(
        Request $request,
        Grid $grid,
        DocumentGenerationService $documentGenerationService,
        EntityManagerInterface $entityManager
    ): Response {
        if (!$this->isCsrfTokenValid('generate_svg' . $grid->getUuid(), $request->getPayload()->getString('_token'))) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => 'Invalid CSRF token'], 400);
            }
            $this->addFlash('error', 'Invalid CSRF token');
            return $this->redirectToRoute('app_grid_edit', ['id' => $grid->getUuid()], Response::HTTP_SEE_OTHER);
        }

        // Check if grid has products
        if ($grid->getProductId()->isEmpty()) {
            $message = $this->translator->trans('grid.generate_svg.no_products', [], 'grid');
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => $message], 400);
            }
            // Für neuen Tab: Zeige Fehlermeldung als HTML anstatt Weiterleitung
            $errorTitle = $this->translator->trans('grid.generate_svg.error_title', [], 'grid');
            return new Response('<html><body><h1>' . htmlspecialchars($errorTitle) . '</h1><p>' . htmlspecialchars($message) . '</p></body></html>',
                400);
        }

        try {
            // Erstelle ein temporäres Task-Objekt (nicht in DB gespeichert)
            $task = new Task();
            $task->setUuid(Uuid::v4()->toRfc4122());
            $task->setUserId($this->getUser());
            $task->setGridId($grid);
            #$grid->getLaserId()->setSvgMode(SvgMode::TRANSFORM);
            $task->setStatus(TaskStatuses::ToProcess);
            $task->setCtime(new DateTimeImmutable());
            $task->setMtime(new DateTimeImmutable());

            // Berechne die maximale Anzahl von Produkten (max columns * max rows)
            $maxProducts = $grid->getColumnsMax() * $grid->getRowsMax();

            // Hole das erste Produkt aus dem Grid
            $gridProducts = $grid->getProductId();
            if ($gridProducts->isEmpty()) {
                throw new RuntimeException('Keine Produkte im Grid gefunden');
            }

            $product = $gridProducts->first();

            // Erstelle realistische OrderPositions mit Demo-Daten (nicht in DB gespeichert)
            for ($i = 0; $i < $maxProducts; $i++) {
                // Verwende DemoDataService für realistische Demo-Order
                $demoOrder = $this->createDemoOrderForPreview($this->getUser(), [$product], $i + 1, $entityManager);

                // Hole die erste OrderPosition aus der Demo-Order
                $demoOrderPositions = $demoOrder->getOrderPositions();
                if (!$demoOrderPositions->isEmpty()) {
                    $demoOrderPosition = $demoOrderPositions->first();

                    // Füge OrderPosition zum Task hinzu
                    $task->addOrderPosition($demoOrderPosition);
                }
            }

            // Generiere SVG für Seite 1 (einseitig, keine Vorschau)
            $svgContent = $documentGenerationService->generateTaskSvg($task, 1, true);

            // Erstelle Response mit SVG für neuen Tab
            $response = new Response($svgContent);
            $response->headers->set('Content-Type', 'image/svg+xml');
            $response->headers->set('Content-Disposition', 'inline');

            return $response;

        } catch (Exception $e) {
            $message = $this->translator->trans('grid.generate_svg.error', [], 'grid') . ': ' . $e->getMessage();
            if ($request->isXmlHttpRequest()) {
                return $this->json(['success' => false, 'message' => $message], 500);
            }
            // Für neuen Tab: Zeige Fehlermeldung als HTML anstatt Weiterleitung
            $errorTitle = $this->translator->trans('grid.generate_svg.error_title', [], 'grid');
            return new Response('<html><body><h1>' . htmlspecialchars($errorTitle) . '</h1><p>' . htmlspecialchars($message) . '</p></body></html>',
                500);
        }
    }


    #[Route('/{id}', name: 'app_grid_delete', methods: ['POST'])]
    #[RequiresFeatureAccess('grids')]
    public function delete(Request $request, Grid $grid, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . $grid->getUuid(), $request->getPayload()->getString('_token'))) {
            if ($this->gridService->isGridReferenced($grid)) {
                $this->addFlash('error', $this->translator->trans('grid.delete.disabled_tooltip', [], 'grid'));
            } else {
                $entityManager->remove($grid);
                $entityManager->flush();
            }
        }

        return $this->redirectToRoute('app_grid_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Erstellt eine realistische Demo-Order für die SVG-Vorschau (nicht in DB gespeichert)
     * Basiert auf der DemoDataService-Logik für schöne Namen und Personalisierungen
     */
    private function createDemoOrderForPreview(
        User $user,
        array $products,
        int $orderNumber,
        EntityManagerInterface $entityManager
    ): Order {
        // Demo-Daten Arrays (aus DemoDataService kopiert)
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

        // Zufälliger Channel
        $channelKeys = array_keys($channels);
        $channel = $channelKeys[array_rand($channelKeys)];
        $channelName = $channels[$channel];

        // Generiere Order ID
        $orderId = $orderPrefixes[$channel] . '-PREV-' . str_pad((string)$orderNumber, 4, '0', STR_PAD_LEFT);

        // Erstelle Order
        $order = new Order();
        $order->setUuid(Uuid::v4()->toRfc4122());
        $order->setUser($user);
        $order->setOrderId($orderId);
        $order->setExternalReference($orderId);
        $order->setChannel($channel);
        $order->setChannelName($channelName);
        $order->setStatus(OrderStatuses::ToProcess);

        // Zufälliger Kunde
        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $order->setFirstname($firstName);
        $order->setLastname($lastName);

        // Erstellungszeit
        $createdAt = new DateTimeImmutable();
        $order->setCtime($createdAt);
        $order->setMtime($createdAt);

        // Füge OrderPosition hinzu
        $product = $products[0]; // Verwende das erste Produkt

        $position = new OrderPosition();
        $position->setUuid(Uuid::v4()->toRfc4122());
        $position->setOrderId($order);
        $position->setProductId($product);
        $position->setUserId($user);

        // Create single OrderPosition (quantity handling is now done by creating multiple entries)
        // The quantity logic is now handled by creating multiple OrderPosition entries

        // Zufälliger Preis (10-150 EUR)
        $price = rand(1000, 15000) / 100;
        $position->setPrice($price);

        // Setze Seiten basierend auf Produkt
        $position->setSides($product->getSides() ?? 1);

        // Generiere realistische Personalisierung basierend auf DemoDataService-Logik
        $elements = $this->generatePersonalizationElementsForPreview($product, $entityManager);
        if (!empty($elements)) {
            $position->setElements($elements);
        }

        $position->setCtime($createdAt);
        $position->setMtime($createdAt);

        $order->addOrderPosition($position);

        return $order;
    }

    /**
     * Generiert realistische Personalisierungs-Elemente für die Vorschau
     * Basiert auf der DemoDataService-Logik
     */
    private function generatePersonalizationElementsForPreview(
        Product $product,
        EntityManagerInterface $entityManager
    ): array {
        $elements = [];
        $productElements = $product->getElements() ?? [];

        // Hole verfügbare Images für Icons
        $availableImages = $this->getAvailableImagesForUser($this->getUser(), $entityManager);

        // Generiere Personalisierung basierend auf Produkt-Elementen
        foreach ($productElements as $element) {
            // Starte mit einer kompletten Kopie des Produkt-Elements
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
                'vertical_alignment' => $element['vertical_alignment'] ?? 'top',
                'border_distance' => $element['border_distance'] ?? 0,
                'side' => $element['side'] ?? 1
            ];

            // Füge zusätzliche Felder hinzu, falls sie im Original-Element existieren
            if (isset($element['image'])) {
                $personalized['image'] = $element['image'];
            }
            if (isset($element['image_position'])) {
                $personalized['image_position'] = $element['image_position'];
            }
            if (isset($element['icon'])) {
                $personalized['icon'] = $element['icon'];
            }

            // Handle Text-Personalisierung - nur das Text-Feld überschreiben
            if ($element['type'] === 'text' || $element['type'] === 'text_with_image') {
                // Generiere zufälligen Personalisierungstext basierend auf Produkttyp
                $productName = strtolower($product->getName());

                if (str_contains($productName, 'schlüsselanhänger')) {
                    $personalized['text'] = $this->generateKeyringTextForPreview();
                } elseif (str_contains($productName, 'kugelschreiber')) {
                    $personalized['text'] = $this->generatePenTextForPreview();
                } elseif (str_contains($productName, 'namensschild')) {
                    $personalized['text'] = $this->generateNameplateTextForPreview();
                } elseif (str_contains($productName, 'türschild')) {
                    $personalized['text'] = $this->generateDoorSignTextForPreview();
                } elseif (str_contains($productName, 'weinflaschen')) {
                    $personalized['text'] = $this->generateWineTextForPreview();
                } elseif (str_contains($productName, 'hundemarke')) {
                    $personalized['text'] = $this->generateDogTagTextForPreview($element['side'] ?? 1);
                } else {
                    // Generischer Text
                    $personalized['text'] = $this->generateGenericTextForPreview();
                }
            }

            // Für Bild-Elemente, behalte die Original-Text/Bild-Referenz
            if ($element['type'] === 'image' && $availableImages) {
                $randomImage = $availableImages[array_rand($availableImages)];
                $personalized['icon'] = $randomImage->getName();
            }

            // Füge zufälliges Icon hinzu, wenn verfügbar und noch kein Icon gesetzt ist
            if (($element['type'] === 'text_with_image' || $element['type'] === 'text') &&
                !isset($personalized['icon']) &&
                !empty($availableImages) &&
                random_int(1, 100) <= 50) {

                $randomImage = $availableImages[array_rand($availableImages)];
                $personalized['icon'] = $randomImage->getName();
            }

            $elements[] = $personalized;
        }

        return $elements;
    }

    /**
     * Holt verfügbare Images für den Benutzer
     */
    private function getAvailableImagesForUser(User $user, EntityManagerInterface $entityManager): array
    {
        return $entityManager->getRepository(Image::class)
            ->findBy(['user' => $user], ['name' => 'ASC'], 10); // Maximal 10 Images für Performance
    }

    private function generateKeyringTextForPreview(): string
    {
        $texts = [
            'Für meinen Schatz',
            'Weltbester Papa',
            'Beste Mama',
            'Traumfrau',
            'Lieblingsmensch',
            'Glücksbringer',
            'Schutzengel',
            'Familie Mustermann',
            'Nur für Dich'
        ];

        return $texts[array_rand($texts)];
    }

    private function generatePenTextForPreview(): string
    {
        $companies = [
            'Tech Solutions GmbH',
            'Digital Innovations AG',
            'Smart Systems KG',
            'Future Works GmbH',
            'Creative Minds AG',
            'Innovation Hub',
            'NextGen Solutions',
            'Digital Pioneers'
        ];

        return $companies[array_rand($companies)];
    }

    private function generateNameplateTextForPreview(): string
    {
        $firstNames = ['Max', 'Anna', 'Peter', 'Julia', 'Thomas', 'Sarah'];
        $lastNames = ['Müller', 'Schmidt', 'Weber', 'Fischer', 'Wagner'];
        $departments = [
            'Geschäftsführung',
            'Vertrieb',
            'Marketing',
            'IT-Abteilung',
            'Personal',
            'Buchhaltung'
        ];

        $firstName = $firstNames[array_rand($firstNames)];
        $lastName = $lastNames[array_rand($lastNames)];
        $department = $departments[array_rand($departments)];

        return $firstName . ' ' . $lastName . " " . $department;
    }

    private function generateDoorSignTextForPreview(): string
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

    private function generateWineTextForPreview(): string
    {
        $year = rand(2020, 2024);
        $events = [
            "Zur Hochzeit von Anna & Max 14.06.$year",
            "Zum Geburtstag " . rand(1, 28) . "." . rand(1, 12) . ".$year",
            "Firmenjubiläum 25 Jahre $year"
        ];

        return "Jahrgang $year " . $events[array_rand($events)];
    }

    private function generateDogTagTextForPreview(int $side): string
    {
        $dogNames = ['Bello', 'Luna', 'Max', 'Bella', 'Rocky', 'Lucy'];

        if ($side === 1) {
            $dogName = $dogNames[array_rand($dogNames)];
            $phone = '0' . rand(150, 179) . '-' . rand(1000000, 9999999);
            return $dogName . " - " . $phone;
        }

        return "Wenn gefunden bitte anrufen";
    }

    private function generateGenericTextForPreview(): string
    {
        $texts = [
            'चूंकि राष्ट्रों के',
            'Ihr Text hier',
            'ولما كانت',
            'Demo 国連総',
            'Test Beschriftung'
        ];

        return $texts[array_rand($texts)];
    }
}
