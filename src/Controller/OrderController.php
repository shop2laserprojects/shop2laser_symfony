<?php

namespace App\Controller;

use App\Config\OrderStatuses;
use App\Entity\Order;
use App\Form\OrderType;
use App\Repository\OrderRepository;
use App\Repository\OrderImportJobRepository;
use App\Service\TaskService;
use App\Service\UuidService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/order')]
final class OrderController extends AbstractController
{
    public function __construct(
        private TranslatorInterface $translator,
        private UuidService $uuidService,
        private EntityManagerInterface $entityManager
    ) {
    }

    #[Route(name: 'app_order_index', methods: ['GET'])]
    public function index(
        Request $request,
        OrderRepository $orderRepository,
        OrderImportJobRepository $orderImportJobRepository
    ): Response {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);

        // Validate limit to prevent abuse
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }

        $offset = ($page - 1) * $limit;

        $queryBuilder = $orderRepository->createQueryBuilder('o')
            ->where('o.User = :user')
            ->setParameter('user', $this->getUser());

        if ($searchTerm = $request->query->get('search')) {
            $queryBuilder->andWhere('o.order_id LIKE :search OR o.firstname LIKE :search OR o.lastname LIKE :search')
                ->setParameter('search', '%' . $searchTerm . '%');
        }

        $status = $request->query->get('status');
        if ($status !== null) {
            // If status is explicitly set (even if empty), use it
            if ($status !== '') {
                $queryBuilder->andWhere('o.status = :status')
                    ->setParameter('status', $status);
            }
        } else {
            // Default to 'toProcess' status when no status filter is applied
            $queryBuilder->andWhere('o.status = :status')
                ->setParameter('status', 'toProcess');
        }

        if ($channel = $request->query->get('channel')) {
            $queryBuilder->andWhere('o.channel = :channel')
                ->setParameter('channel', $channel);
        }

        // Handle sorting
        $sortBy = $request->query->get('sort_by', 'ctime');
        $sortDirection = $request->query->get('sort_direction', 'desc');

        // Validate sort direction
        $sortDirection = in_array(strtolower($sortDirection), ['asc', 'desc']) ? strtolower($sortDirection) : 'desc';

        // Map sort fields to actual database columns
        $sortFieldMap = [
            'status' => 'o.status',
            'orderId' => 'o.order_id', 
            'firstname' => 'o.firstname',
            'channel' => 'o.channel',
            'ctime' => 'o.ctime'
        ];

        $sortField = $sortFieldMap[$sortBy] ?? 'o.ctime';
        $queryBuilder->orderBy($sortField, $sortDirection);

        // Get total count for pagination
        $totalItems = (clone $queryBuilder)
            ->select('COUNT(o.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        // Get paginated results
        $orders = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $totalPages = ceil($totalItems / $limit);

        // Calculate pagination range
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        $channels = $orderRepository->findDistinctChannels($this->getUser());
        $statusCounts = $orderRepository->countOrdersByStatusGroupedForUser($this->getUser());

        // Get import-related data
        $hasRunningImport = $orderImportJobRepository->hasRunningImportForUser($this->getUser());
        $latestImport = $orderImportJobRepository->findLatestForUser($this->getUser());

        // Process import details for display
        $importDetails = null;
        if ($latestImport && $latestImport->isCompleted()) {
            $importDetails = $this->processImportStatsForDisplay($latestImport->getImportStats());
        }

        return $this->render('order/index.html.twig', [
            'orders' => $orders,
            'statuses' => OrderStatuses::cases(),
            'status_counts' => $statusCounts,
            'channels' => $channels,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'limit' => $limit,
            'allowed_limits' => $allowedLimits,
            'pagination_range' => $paginationRange,
            'start_item' => $offset + 1,
            'end_item' => min($offset + $limit, $totalItems),
            'has_running_import' => $hasRunningImport,
            'latest_import' => $latestImport,
            'import_details' => $importDetails,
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

    #[Route('/new', name: 'app_order_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $order = new Order();
        $order->setUser($this->getUser());

        $form = $this->createForm(OrderType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($order);
            $entityManager->flush();

            return $this->redirectToRoute('app_order_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('order/new.html.twig', [
            'order' => $order,
            'form' => $form,
        ]);
    }

    #[Route('/{uuid}', name: 'app_order_show', methods: ['GET'], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function show(string $uuid, OrderRepository $orderRepository): Response
    {
        $order = $orderRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$order) {
            throw $this->createNotFoundException('Order not found');
        }

        // Check if the user is the owner of the order
        $this->denyAccessUnlessGranted('view', $order);

        return $this->render('order/show.html.twig', [
            'order' => $order,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'app_order_edit', methods: [
        'GET',
        'POST'
    ], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function edit(
        string $uuid,
        Request $request,
        OrderRepository $orderRepository,
        EntityManagerInterface $entityManager,
        TaskService $taskService
    ): Response {
        $order = $orderRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$order) {
            throw $this->createNotFoundException('Order not found');
        }

        // Check if the user is the owner of the order
        $this->denyAccessUnlessGranted('edit', $order);

        $form = $this->createForm(OrderType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ignoreOrder = $form->get('ignoreOrder')->getData();

            if ($ignoreOrder) {
                // Set status to skipped
                $order->setStatus(OrderStatuses::Skipped);
            } else {
                // If checkbox is unchecked, recalculate status based on tasks
                $taskService->updateOrderStatus($order);
            }

            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('order.flash.order_saved_successfully', [], 'order'));
            return $this->redirectToRoute('app_order_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('order/edit.html.twig', [
            'order' => $order,
            'form' => $form,
        ]);
    }

    #[Route('/{uuid}', name: 'app_order_delete', methods: ['POST'], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function delete(
        string $uuid,
        Request $request,
        OrderRepository $orderRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $order = $orderRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$order) {
            throw $this->createNotFoundException('Order not found');
        }

        // Check if the user is the owner of the order
        $this->denyAccessUnlessGranted('delete', $order);

        if ($this->isCsrfTokenValid('delete' . $order->getUuid(), $request->request->get('_token'))) {
            $entityManager->remove($order);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_order_index', [], Response::HTTP_SEE_OTHER);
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
