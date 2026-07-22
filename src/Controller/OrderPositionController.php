<?php

namespace App\Controller;

use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Form\OrderPositionType;
use App\Repository\OrderPositionRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/order-positions')]
class OrderPositionController extends AbstractController
{
    private OrderPositionRepository $orderPositionRepository;

    public function __construct(OrderPositionRepository $orderPositionRepository)
    {
        $this->orderPositionRepository = $orderPositionRepository;
    }

    // Diese Route muss VOR der {gridId} Route definiert werden!
    #[Route('/count', name: 'app_order_positions_count', methods: ['GET'])]
    public function getPositionsCount(EntityManagerInterface $entityManager): JsonResponse
    {
        try {
            // Zuerst alle verfügbaren Grids des Benutzers holen
            $gridsQb = $entityManager->createQueryBuilder()
                ->select('g.uuid')
                ->from(\App\Entity\Grid::class, 'g')
                ->where('g.user_id = :user')
                ->setParameter('user', $this->getUser());

            $allGrids = $gridsQb->getQuery()->getResult();

            // Initialisiere alle Grids mit 0
            $counts = array_fill_keys(
                array_map(fn($g) => $g['uuid'], $allGrids),
                0
            );

            // Dann die tatsächlichen Zählungen holen
            $qb = $this->orderPositionRepository->createQueryBuilder('op')
                ->select('g.uuid', 'COUNT(DISTINCT op.uuid) as count')
                ->join('op.product_id', 'p')
                ->join('op.order_id', 'o')
                ->join('p.grids', 'g')
                ->where('o.User = :user')
                ->andWhere('o.status IN (:statuses)')
                ->andWhere('op.user_id = :user')
                ->andWhere('op.task_id IS NULL')
                ->groupBy('g.uuid')
                ->setParameter('user', $this->getUser())
                ->setParameter('statuses', ['toProcess', 'partiallyProcessed']);

            $results = $qb->getQuery()->getResult();

            foreach ($results as $result) {
                if (isset($counts[$result['uuid']])) {
                    $counts[$result['uuid']] = (int)$result['count'];
                }
            }

            return $this->json($counts);
        } catch (\Exception $e) {
            return $this->json([
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 500);
        }
    }

    #[Route('/{gridId}', name: 'app_order_positions_by_grid', methods: ['GET'])]
    public function getOrderPositions(string $gridId, OrderPositionRepository $orderPositionRepository): JsonResponse
    {
        $user = $this->getUser();

        $queryBuilder = $orderPositionRepository->createQueryBuilder('op')
            ->leftJoin('op.product_id', 'p') // Join OrderPosition with Product
            ->leftJoin('p.grids', 'g') // Join Product with Grid (ManyToMany via grid_product)
            ->leftJoin('op.order_id', 'o') // Join OrderPosition with Order
            ->where('g.uuid = :gridId') // Ensure we are filtering by the correct grid
            ->andWhere('op.user_id = :user') // Ensure the order position belongs to the user
            ->andWhere('p.user_id = :user') // Ensure the order position belongs to the user
            ->andWhere('g.user_id = :user') // Ensure the grid belongs to the logged-in user
            ->andWhere('o.User = :user') // Ensure the order position belongs to the user
            ->andWhere('op.task_id IS NULL') // Ensure the task_id is empty
            ->andWhere('o.status IN (:statuses)') // Only include orders with toProcess or partiallyProcessed status
            ->orderBy('o.ctime', 'ASC')
            ->setParameter('gridId', $gridId)
            ->setParameter('user', $user)
            ->setParameter('statuses', ['toProcess', 'partiallyProcessed']);

        $orderPositions = $queryBuilder->getQuery()->getResult();

        $data = [];
        foreach ($orderPositions as $position) {
            $order = $position->getOrderId();

            $data[] = [
                'uuid' => $position->getUuid(),
                'product_name' => $position->getProductId() ? $position->getProductId()->getName() : null,
                'text' => $this->extractTextFromElements($position),
                'color' => $this->extractColorFromElements($position),
                'order_id' => $order ? $order->getOrderId() : null,
                'firstname' => $order ? $order->getFirstname() : null,
                'lastname' => $order ? $order->getLastname() : null,
                'order_ctime' => $order?->getCtime()?->format(DATE_ATOM),
            ];
        }

        return new JsonResponse($data);
    }

    /**
     * Extract text from the first text element of an OrderPosition (or fallback to Product)
     */
    private function extractTextFromElements(OrderPosition $orderPosition): ?string
    {
        // First check if OrderPosition has elements
        $elements = $orderPosition->getElements();
        if (!empty($elements)) {
            // Extract text from the first text element in OrderPosition
            foreach ($elements as $element) {
                if (isset($element['type']) && $element['type'] === 'text' && isset($element['text'])) {
                    return $element['text'];
                }
            }
        }

        // No fallback to old getText() method since it was removed

        // Fallback to product elements
        return $this->extractTextFromProductElements($orderPosition->getProductId());
    }

    /**
     * Extract text from the first text element of a product (used as fallback)
     */
    private function extractTextFromProductElements(?Product $product): ?string
    {
        if (!$product || empty($product->getElements())) {
            return null;
        }

        // Extract text from the first text element
        foreach ($product->getElements() as $element) {
            if (isset($element['type']) && $element['type'] === 'text' && isset($element['text'])) {
                return $element['text'];
            }
        }

        return null;
    }

    /**
     * Extract color from the first element of an OrderPosition (or fallback to Product)
     */
    private function extractColorFromElements(OrderPosition $orderPosition): ?string
    {
        // First check if OrderPosition has elements
        $elements = $orderPosition->getElements();
        if (!empty($elements)) {
            // Extract color from the first element in OrderPosition
            foreach ($elements as $element) {
                if (isset($element['color'])) {
                    return $element['color'];
                }
            }
        }

        // No fallback to old getColor() method since it was removed

        // Fallback to product elements
        return $this->extractColorFromProductElements($orderPosition->getProductId());
    }

    private function extractColorFromProductElements(?Product $product): ?string
    {
        if (!$product || empty($product->getElements())) {
            return null;
        }

        // Extract color from the first element
        foreach ($product->getElements() as $element) {
            if (isset($element['color'])) {
                return $element['color'];
            }
        }

        return null;
    }

    #[Route('/new/{uuid}', name: 'app_order_position_new', methods: [
        'GET',
        'POST'
    ], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function new(
        Request $request,
        string $uuid,
        OrderRepository $orderRepository,
        EntityManagerInterface $entityManager
    ): Response {
        // Get order and verify ownership
        $order = $orderRepository->findOneByUuid($uuid);
        if (!$order || $order->getUser() !== $this->getUser()) {
            throw $this->createNotFoundException('Order not found');
        }

        // Create new OrderPosition and set Order
        $orderPosition = new OrderPosition();
        $orderPosition->setOrderId($order);
        $orderPosition->setUserId($this->getUser());

        // Form handling
        $form = $this->createForm(OrderPositionType::class, $orderPosition);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Set timestamps
            $now = new DateTime();
            $orderPosition->setCtime($now);
            $orderPosition->setMtime($now);

            // Note: Old fields (text, color, font, size, icon) have been removed
            // All data is now stored in the elements array

            $entityManager->persist($orderPosition);
            $entityManager->flush();

            return $this->redirectToRoute('app_order_show', ['uuid' => $uuid]);
        }

        return $this->render('order_position/new.html.twig', [
            'order' => $order,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{uuid}/edit', name: 'app_order_position_edit', methods: [
        'GET',
        'POST'
    ], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function edit(
        string $uuid,
        Request $request,
        OrderPositionRepository $orderPositionRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $orderPosition = $orderPositionRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$orderPosition) {
            throw $this->createNotFoundException('Order position not found');
        }

        // Verify ownership
        if ($orderPosition->getUserId() !== $this->getUser()) {
            throw $this->createNotFoundException('Order position not found');
        }

        $orderId = $orderPosition->getOrderId()->getUuid();

        $form = $this->createForm(OrderPositionType::class, $orderPosition);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Update timestamp
            $orderPosition->setMtime(new DateTime());

            // Get the original elements from the order position
            $elements = $orderPosition->getElements();
            $updated = false;

            if (!empty($elements)) {
                // Process the form data for each element
                foreach ($elements as $index => &$element) {
                    $elementPrefix = "element_{$index}_";

                    // Update text if provided
                    if ($form->has("{$elementPrefix}text")) {
                        $newText = $form->get("{$elementPrefix}text")->getData();
                        if ($newText !== null && $newText !== $element['text']) {
                            $element['text'] = $newText;
                            $updated = true;
                        }
                    }

                    // Update color if provided
                    if ($form->has("{$elementPrefix}color")) {
                        $newColor = $form->get("{$elementPrefix}color")->getData();
                        if ($newColor !== null && $newColor !== $element['color']) {
                            $element['color'] = $newColor;
                            $updated = true;
                        }
                    }

                    // Update font if provided
                    if ($form->has("{$elementPrefix}font")) {
                        $newFont = $form->get("{$elementPrefix}font")->getData();
                        if ($newFont !== null && $newFont !== $element['font']) {
                            $element['font'] = $newFont;
                            $updated = true;
                        }
                    }

                    // Update top position if provided
                    if ($form->has("{$elementPrefix}top")) {
                        $newTop = $form->get("{$elementPrefix}top")->getData();
                        if ($newTop !== null && $newTop !== ($element['top'] ?? 0)) {
                            $element['top'] = $newTop;
                            $updated = true;
                        }
                    }

                    // Update font_size if provided
                    if ($form->has("{$elementPrefix}font_size")) {
                        $newFontSize = $form->get("{$elementPrefix}font_size")->getData();
                        if ($newFontSize !== null && $newFontSize !== ($element['font_size'] ?? 12)) {
                            $element['font_size'] = $newFontSize;
                            $updated = true;
                        }
                    }

                    // Update alignment if provided
                    if ($form->has("{$elementPrefix}alignment")) {
                        $newAlignment = $form->get("{$elementPrefix}alignment")->getData();
                        if ($newAlignment !== null && $newAlignment !== ($element['alignment'] ?? 'left')) {
                            $element['alignment'] = $newAlignment;
                            $updated = true;
                        }
                    }

                    // Update border_distance if provided
                    if ($form->has("{$elementPrefix}border_distance")) {
                        $newBorderDistance = $form->get("{$elementPrefix}border_distance")->getData();
                        if ($newBorderDistance !== null && $newBorderDistance !== ($element['border_distance'] ?? 10)) {
                            $element['border_distance'] = $newBorderDistance;
                            $updated = true;
                        }
                    }
                }

                // If any element was updated, update the elements array
                if ($updated) {
                    $orderPosition->setElements($elements);

                    // Note: Legacy fields (text, color, font, size) have been removed
                    // All data is now stored in the elements array only
                }
            }

            $entityManager->flush();

            return $this->redirectToRoute('app_order_show', ['uuid' => $orderId]);
        }

        return $this->render('order_position/edit.html.twig', [
            'order_position' => $orderPosition,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{uuid}', name: 'app_order_position_delete', methods: ['POST'], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function delete(
        string $uuid,
        Request $request,
        OrderPositionRepository $orderPositionRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $orderPosition = $orderPositionRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$orderPosition) {
            throw $this->createNotFoundException('Order position not found');
        }

        // Verify ownership
        if ($orderPosition->getUserId() !== $this->getUser()) {
            throw $this->createNotFoundException('Order position not found');
        }

        $orderId = $orderPosition->getOrderId()->getUuid();

        if ($this->isCsrfTokenValid('delete' . $orderPosition->getUuid(), $request->request->get('_token'))) {
            $entityManager->remove($orderPosition);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_order_show', ['uuid' => $orderId]);
    }
}
