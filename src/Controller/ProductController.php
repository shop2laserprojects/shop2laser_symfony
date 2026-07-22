<?php

namespace App\Controller;

use App\Config\ProductElementTypes;
use App\Entity\Product;
use App\Entity\ProductImportJob;
use App\Form\ProductType;
use App\Message\ProcessProductImportMessage;
use App\Repository\ProductImportJobRepository;
use App\Repository\ProductRepository;
use App\Service\ColorService;
use App\Service\FontService;
use App\Service\ProductImportService;
use App\Service\DocumentGenerationService;
use App\Entity\Grid;
use App\Entity\OrderPosition;
use App\Entity\Image;
use App\Config\GridOrientations;
use App\Config\SvgMode;
use App\Service\ProductService;
use App\Service\UuidService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/product')]
final class ProductController extends AbstractController
{
    private ProductService $productService;
    private TranslatorInterface $translator;
    private ColorService $colorService;

    public function __construct(
        ProductService $productService,
        TranslatorInterface $translator,
        ColorService $colorService
    )
    {
        $this->productService = $productService;
        $this->translator = $translator;
        $this->colorService = $colorService;
    }

    #[Route(name: 'app_product_index', methods: ['GET'])]
    public function index(
        Request $request,
        ProductRepository $productRepository,
        ProductImportService $productImportService
    ): Response {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);

        // Validate limit to prevent abuse
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }

        $offset = ($page - 1) * $limit;

        $queryBuilder = $productRepository->createQueryBuilder('p')
            ->where('p.user_id = :user')
            ->setParameter('user', $this->getUser());

        if ($search = $request->query->get('search')) {
            $queryBuilder->andWhere('p.name LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        // Get total count for pagination
        $totalItems = (clone $queryBuilder)
            ->select('COUNT(p.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        // Get paginated results
        $products = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $totalPages = ceil($totalItems / $limit);

        // Calculate pagination range
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        // Get import-related data
        $availableChannels = $productImportService->getAvailableChannelsForUser($this->getUser());
        $hasRunningImport = $productImportService->hasRunningImportForUser($this->getUser());
        $latestImport = $productImportService->getLatestImportForUser($this->getUser());
        $importHistory = $productImportService->getImportHistoryForUser($this->getUser(), 5);

        return $this->render('product/index.html.twig', [
            'products' => $products,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'limit' => $limit,
            'allowed_limits' => $allowedLimits,
            'pagination_range' => $paginationRange,
            'start_item' => $offset + 1,
            'end_item' => min($offset + $limit, $totalItems),
            'product_service' => $this->productService,
            'available_channels' => $availableChannels,
            'has_running_import' => $hasRunningImport,
            'latest_import' => $latestImport,
            'import_history' => $importHistory,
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

    #[Route('/new', name: 'app_product_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, FontService $fontService, UuidService $uuidService): Response
    {
        $product = new Product();
        $product->setUserId($this->getUser());

        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Handle ProductChannels - remove empty channels and check for duplicates
            $channelsToRemove = [];
            $seenChannels = [];
            $hasDuplicates = false;
            
            foreach ($product->getProductChannels() as $productChannel) {
                if (empty($productChannel->getChannel()) || empty($productChannel->getExternalId())) {
                    // Mark empty channels for removal
                    $channelsToRemove[] = $productChannel;
                } else {
                    // Check for duplicate channels
                    $channelName = $productChannel->getChannel();
                    if (isset($seenChannels[$channelName])) {
                        $this->addFlash('error', $this->translator->trans('product.error.duplicate_channel', [], 'product'));
                        $hasDuplicates = true;
                    } else {
                        $seenChannels[$channelName] = true;
                        // Prepare valid channels
                        if (!$productChannel->getUuid()) {
                            $productChannel->setUuid($uuidService->generateUuid());
                        }
                        if (!$productChannel->getProduct()) {
                            $productChannel->setProduct($product);
                        }
                    }
                }
            }
            
            // If duplicates found, redirect back with error message
            if ($hasDuplicates) {
                return $this->redirectToRoute('app_product_new', [], Response::HTTP_SEE_OTHER);
            }
            
            // Remove empty channels from the collection
            foreach ($channelsToRemove as $channelToRemove) {
                $product->removeProductChannel($channelToRemove);
            }

            $entityManager->persist($product);
            $entityManager->flush();

            return $this->redirectToRoute('app_product_edit', [
                'id' => $product->getUuid(),
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->render('product/new.html.twig', [
            'product' => $product,
            'form' => $form,
            'product_service' => $this->productService,
            'availableTypes' => ProductElementTypes::cases(),
            'availableColors' => $this->colorService->getAccessibleColors($this->getUser()),
            'colorMap' => $this->colorService->getColorMap($this->getUser()),
            'availableFonts' => $fontService->getAllAvailableFonts($this->getUser()) // Hier den aktuellen Benutzer übergeben
        ]);



    }

    #[Route('/{id}', name: 'app_product_show', methods: ['GET'])]
    public function show(Product $product): Response
    {
        return $this->render('product/show.html.twig', [
            'product' => $product,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_product_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        Product $product,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
        FontService $fontService,
        UuidService $uuidService
    ): Response {
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Handle ProductChannels - remove empty channels and check for duplicates
            $channelsToRemove = [];
            $seenChannels = [];
            $hasDuplicates = false;
            
            foreach ($product->getProductChannels() as $productChannel) {
                if (empty($productChannel->getChannel()) || empty($productChannel->getExternalId())) {
                    // Mark empty channels for removal
                    $channelsToRemove[] = $productChannel;
                } else {
                    // Check for duplicate channels
                    $channelName = $productChannel->getChannel();
                    if (isset($seenChannels[$channelName])) {
                        $this->addFlash('error', $this->translator->trans('product.error.duplicate_channel', [], 'product'));
                        $hasDuplicates = true;
                    } else {
                        $seenChannels[$channelName] = true;
                        // Prepare valid channels
                        if (!$productChannel->getUuid()) {
                            $productChannel->setUuid($uuidService->generateUuid());
                        }
                        if (!$productChannel->getProduct()) {
                            $productChannel->setProduct($product);
                        }
                    }
                }
            }
            
            // If duplicates found, redirect back with error message
            if ($hasDuplicates) {
                return $this->redirectToRoute('app_product_edit', ['id' => $product->getUuid()], Response::HTTP_SEE_OTHER);
            }
            
            // Remove empty channels from the collection
            foreach ($channelsToRemove as $channelToRemove) {
                $product->removeProductChannel($channelToRemove);
            }

            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('flash.product_saved_successfully', [], 'product'));
            return $this->redirectToRoute('app_product_edit', ['id' => $product->getUuid()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('product/edit.html.twig', [
            'product' => $product,
            'form' => $form,
            'product_service' => $this->productService,
            'availableTypes' => ProductElementTypes::cases(),
            'availableColors' => $this->colorService->getAccessibleColors($this->getUser()),
            'colorMap' => $this->colorService->getColorMap($this->getUser()),
            'availableFonts' => $fontService->getAllAvailableFonts($this->getUser()) // Hier den aktuellen Benutzer übergeben
        ]);
    }

    #[Route('/{id}', name: 'app_product_delete', methods: ['POST'])]
    public function delete(Request $request, Product $product, EntityManagerInterface $entityManager): Response
    {
        if ($this->productService->isProductReferenced($product)) {
            $this->addFlash('error', 'Product is referenced by an order and cannot be deleted');
            return $this->redirectToRoute('app_product_index');
        }

        if ($this->isCsrfTokenValid('delete' . $product->getUuid(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($product);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_product_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/element', name: 'app_product_element_add', methods: ['POST'])]
    public function addElement(Request $request, Product $product, EntityManagerInterface $entityManager): JsonResponse
    {
        // Gather existing elements
        $elements = $product->getElements() ?? [];

        // Parse new element data (JSON or form style)
        $data = $request->toArray(); // e.g. { "type":"text", "color":"#FF0000", etc. }

        // Generate a unique ID for this new element to track it
        $data['id'] = uniqid('el_', true);

        // Ensure name field is included (fallback if not provided)
        if (!isset($data['name']) || empty($data['name'])) {
            $data['name'] = '';
        }

        // Append the new element
        $elements[] = $data;

        // Save
        $product->setElements($elements);
        $entityManager->flush();

        return $this->json([
            'status' => 'ok',
            'message' => 'Element added',
            'elements' => $product->getElements()
        ]);
    }

    #[Route('/{id}/element/{elementId}', name: 'app_product_element_edit', methods: ['POST'])]
    public function editElement(
        Request $request,
        Product $product,
        EntityManagerInterface $entityManager,
        string $elementId
    ): JsonResponse {
        $elements = $product->getElements() ?? [];
        $payload = $request->toArray();

        // Find element by 'id'
        foreach ($elements as $index => $item) {
            if (($item['id'] ?? null) === $elementId) {
                // Update partial fields
                foreach ($payload as $key => $value) {
                    $elements[$index][$key] = $value;
                }
                // Overwrite 'id' to keep it stable
                $elements[$index]['id'] = $elementId;

                // Ensure name field is preserved (fallback if not provided)
                if (!isset($elements[$index]['name'])) {
                    $elements[$index]['name'] = '';
                }

                // Save & flush
                $product->setElements($elements);
                $entityManager->flush();

                return $this->json([
                    'status' => 'ok',
                    'message' => 'Element updated',
                    'elements' => $product->getElements()
                ]);
            }
        }

        return $this->json(['status' => 'error', 'message' => 'Element not found'], 404);
    }

    #[Route('/{id}/element/{elementId}', name: 'app_product_element_remove', methods: ['DELETE'])]
    public function removeElement(
        Product $product,
        EntityManagerInterface $entityManager,
        string $elementId
    ): JsonResponse {
        $elements = $product->getElements() ?? [];

        // Filter out the element by matching ID
        $filteredElements = array_filter($elements, static function ($item) use ($elementId) {
            return ($item['id'] ?? null) !== $elementId;
        });

        // If nothing changed, may not have found the element
        if (count($filteredElements) === count($elements)) {
            return $this->json(['status' => 'error', 'message' => 'Element not found'], 404);
        }

        // Re-index array
        $product->setElements(array_values($filteredElements));
        $entityManager->flush();

        return $this->json([
            'status' => 'ok',
            'message' => 'Element removed',
            'elements' => $product->getElements()
        ]);
    }

    #[Route('/{id}/preview', name: 'app_product_preview', methods: ['POST'])]
    public function generatePreview(
        Request $request,
        Product $product,
        DocumentGenerationService $documentGenerationService,
        EntityManagerInterface $entityManager
    ): Response {
        // Parse request data (form data from JavaScript)
        $data = $request->toArray();
        
        // Erstelle temporäres Produkt mit aktuellen Formular-Daten
        $tempProduct = clone $product;
        
        // Update product dimensions if provided (aber NICHT von Element-Dimensionen überschreiben lassen)
        // Nur echte Produktdimensionen verwenden, nicht elementWidth/elementHeight
        if (isset($data['width']) && !isset($data['elementWidth'])) {
            $tempProduct->setWidth((float)$data['width']);
        }
        if (isset($data['height']) && !isset($data['elementHeight'])) {
            $tempProduct->setHeight((float)$data['height']);
        }
        
        // Kombiniere bestehende Elemente mit dem aktuellen Element aus dem Formular
        $elements = $product->getElements() ?? [];
        $currentSide = (int)($data['side'] ?? 1);
        
        // Wenn ein Element bearbeitet wird, entferne das alte und füge das neue hinzu
        if (!empty($data['id'])) {
            // Element wird bearbeitet - ersetze es
            $elements = array_filter($elements, function($element) use ($data) {
                return ($element['id'] ?? null) !== $data['id'];
            });
        }
        
        // Füge das aktuelle Element hinzu (falls Daten vorhanden)
        if (!empty($data['type'])) {
            $currentElement = [
                'id' => $data['id'] ?? 'preview_' . uniqid(),
                'type' => $data['type'],
                'color' => $data['color'] ?? '00',
                'width' => (float)($data['elementWidth'] ?? $tempProduct->getWidth()),
                'height' => (float)($data['elementHeight'] ?? 20),
                'top' => (float)($data['top'] ?? 0),
                'font_size' => (float)($data['font_size'] ?? 12),
                'font' => $data['font'] ?? 'Go Noto Kurrent-Regular',
                'max_chars' => $data['max_chars'] ?? null,
                'text' => $data['text'] ?? '',
                'alignment' => $data['alignment'] ?? 'left',
                'vertical_alignment' => $data['vertical_alignment'] ?? 'top',
                'border_distance' => (float)($data['border_distance'] ?? 0),
                'side' => $currentSide,
                'image_position' => $data['image_position'] ?? 'right',
                'slot_name' => $data['slot_name'] ?? null,
                'name' => $data['name'] ?? '',
            ];
            
            $elements[] = $currentElement;
        }
        
        // Füge Demo-Bilder für Text+Bild Elemente hinzu (wie im GridController)
        $elements = $this->addDemoImagesForPreview($elements, $entityManager);
        
        // Generiere SVG-Vorschau mit DocumentGenerationService
        $svgContent = $documentGenerationService->generateProductPreviewSvg(
            $tempProduct, 
            $elements, 
            $currentSide, 
            true, // isPreview
            $this->getUser() // user für Bildladen
        );
        
        // Gib SVG als Response zurück
        $response = new Response($svgContent);
        $response->headers->set('Content-Type', 'image/svg+xml');
        
        return $response;
    }


    /**
     * Fügt Demo-Bilder für Text+Bild Elemente hinzu (wie im GridController)
     * Holt verfügbare Images für den Benutzer und setzt sie in das icon Feld
     */
    private function addDemoImagesForPreview(array $elements, EntityManagerInterface $entityManager): array
    {
        // Hole verfügbare Images für den Benutzer
        $availableImages = $entityManager->getRepository(Image::class)
            ->findBy(['user' => $this->getUser()], ['name' => 'ASC'], 10); // Maximal 10 Images für Performance

        if (empty($availableImages)) {
            return $elements; // Keine Bilder verfügbar
        }

        // Durchlaufe alle Elemente und füge Bilder für Bild-Elemente und Text+Bild Elemente hinzu
        foreach ($elements as &$element) {
            // Für text_with_image Elemente
            if (($element['type'] ?? '') === 'text_with_image' && empty($element['icon'])) {
                // Wähle ein zufälliges Bild aus den verfügbaren Bildern
                $randomImage = $availableImages[array_rand($availableImages)];
                $element['icon'] = $randomImage->getName();
                // Setze die preserveOriginalColor Einstellung vom Bild
                $element['preserve_original_color'] = $randomImage->getPreserveOriginalColor();
            }

            // Für image Elemente
            if (($element['type'] ?? '') === 'image' && !empty($element['icon'])) {
                // Suche das entsprechende Bild und setze die preserveOriginalColor Einstellung
                foreach ($availableImages as $image) {
                    if ($image->getName() === $element['icon']) {
                        $element['preserve_original_color'] = $image->getPreserveOriginalColor();
                        break;
                    }
                }
            }
        }

        return $elements;
    }

    #[Route('/import/schedule', name: 'app_product_import_schedule', methods: ['POST'])]
    public function scheduleImport(
        Request $request,
        ProductImportService $productImportService,
        EntityManagerInterface $entityManager,
        MessageBusInterface $messageBus,
        UuidService $uuidService,
        TranslatorInterface $translator
    ): JsonResponse {
        $user = $this->getUser();

        // Check if user already has a running import
        if ($productImportService->hasRunningImportForUser($user)) {
            return $this->json([
                'status' => 'error',
                'message' => $translator->trans('product.import.error_already_running', [], 'product')
            ], 400);
        }

        // Get selected channels from request
        $selectedChannels = $request->request->all('channels') ?? [];
        if (empty($selectedChannels)) {
            return $this->json([
                'status' => 'error',
                'message' => $translator->trans('product.import.error_no_channels_selected', [], 'product')
            ], 400);
        }

        // Validate that user has access to selected channels
        $availableChannels = $productImportService->getAvailableChannelsForUser($user);
        $invalidChannels = array_diff($selectedChannels, array_keys($availableChannels));
        if (!empty($invalidChannels)) {
            return $this->json([
                'status' => 'error',
                'message' => $translator->trans('product.import.error_invalid_channels',
                    ['channels' => implode(', ', $invalidChannels)], 'product')
            ], 400);
        }

        // Create import job
        $job = new ProductImportJob();
        $job->setUuid($uuidService->generateUuid());
        $job->setUser($user);
        $job->setChannels($selectedChannels);
        $job->setStatus(ProductImportJob::STATUS_PENDING);

        $entityManager->persist($job);
        $entityManager->flush();

        // Dispatch message to queue
        $messageBus->dispatch(new ProcessProductImportMessage($job->getUuid()));

        return $this->json([
            'status' => 'success',
            'message' => $translator->trans('product.import.success_message', [], 'product'),
            'jobId' => $job->getUuid()
        ]);
    }

    #[Route('/import/status/{jobId}', name: 'app_product_import_status', methods: ['GET'])]
    public function getImportStatus(
        string $jobId,
        ProductImportJobRepository $jobRepository
    ): JsonResponse {
        $job = $jobRepository->find($jobId);
        if (!$job || $job->getUser() !== $this->getUser()) {
            return $this->json(['status' => 'error', 'message' => 'Job nicht gefunden'], 404);
        }

        $data = [
            'status' => $job->getStatus(),
            'totalImported' => $job->getTotalImported(),
            'channels' => $job->getChannels(),
            'createdAt' => $job->getCreatedAt()?->format('Y-m-d H:i:s'),
            'startedAt' => $job->getStartedAt()?->format('Y-m-d H:i:s'),
            'completedAt' => $job->getCompletedAt()?->format('Y-m-d H:i:s'),
            'errorMessage' => $job->getErrorMessage(),
            'importDetails' => $job->getImportDetails()
        ];

        return $this->json($data);
    }

    #[Route('/import/available-channels', name: 'app_product_import_available_channels', methods: ['GET'])]
    public function getAvailableChannels(ProductImportService $productImportService): JsonResponse
    {
        $user = $this->getUser();
        $channels = $productImportService->getAvailableChannelsForUser($user);
        $hasRunningImport = $productImportService->hasRunningImportForUser($user);

        return $this->json([
            'channels' => $channels,
            'hasChannels' => !empty($channels),
            'hasRunningImport' => $hasRunningImport
        ]);
    }
}
