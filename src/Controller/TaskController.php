<?php

namespace App\Controller;

use App\Config\TaskStatuses;
use App\Entity\OrderPosition;
use App\Entity\Task;
use App\Form\TaskType;
use App\Repository\TaskRepository;
use App\Repository\LaserRepository;
use App\Security\SubscriptionVoter;
use App\Service\DocumentGenerationService;
use App\Service\EpilogPrintService;
use App\Service\SubscriptionService;
use App\Service\TaskService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use ZipArchive;

#[Route('/task')]
final class TaskController extends AbstractController
{
    private TaskService $taskService;
    private DocumentGenerationService $documentGenerationService;
    private EpilogPrintService $epilogPrintService;
    private SubscriptionService $subscriptionService;
    private TranslatorInterface $translator;


    public function __construct(
        TaskService $taskService,
        DocumentGenerationService $documentGenerationService,
        EpilogPrintService $epilogPrintService,
        SubscriptionService $subscriptionService,
        TranslatorInterface $translator
    ) {
        $this->taskService = $taskService;
        $this->documentGenerationService = $documentGenerationService;
        $this->epilogPrintService = $epilogPrintService;
        $this->subscriptionService = $subscriptionService;
        $this->translator = $translator;
    }

    #[Route(name: 'app_task_index', methods: ['GET'])]
    public function index(
        Request $request,
        TaskRepository $taskRepository,
        LaserRepository $laserRepository,
        EntityManagerInterface $entityManager
    ): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 25);

        // Validate limit to prevent abuse
        $allowedLimits = [25, 50, 100, 250];
        if (!in_array($limit, $allowedLimits)) {
            $limit = 25;
        }

        $offset = ($page - 1) * $limit;

        $queryBuilder = $taskRepository->createQueryBuilder('t')
            ->leftJoin('t.orderPositions', 'op')
            ->leftJoin('op.product_id', 'p')
            ->leftJoin('op.order_id', 'o')
            ->leftJoin('t.grid_id', 'g')
            ->leftJoin('g.laser_id', 'l')
            ->where('t.user_id = :user')
            ->setParameter('user', $this->getUser());

        if ($search = $request->query->get('search')) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->orX(
                    $queryBuilder->expr()->like('o.order_id', ':search'),
                    $queryBuilder->expr()->like('o.firstname', ':search'),
                    $queryBuilder->expr()->like('o.lastname', ':search'),
                    $queryBuilder->expr()->like('op.text', ':search'),
                    $queryBuilder->expr()->like('p.name', ':search')
                )
            )
                ->setParameter('search', '%' . $search . '%');
        }

        if ($status = $request->query->get('status')) {
            $queryBuilder->andWhere('t.status = :status')
                ->setParameter('status', $status);
        }

        // Handle laser filter
        if ($laserUuid = $request->query->get('laser')) {
            $queryBuilder->andWhere('l.uuid = :laser')
                ->setParameter('laser', $laserUuid);
        }

        // Handle sorting
        $sortBy = $request->query->get('sort_by', 'ctime');
        $sortDirection = $request->query->get('sort_direction', 'desc');

        // Validate sort direction
        $sortDirection = in_array(strtolower($sortDirection), ['asc', 'desc']) ? strtolower($sortDirection) : 'desc';

        // Map sort fields to actual database columns
        $sortFieldMap = [
            'taskNumber' => 't.taskNumber',
            'status' => 't.status',
            'laser' => 'l.name',
            'grid' => 'g.name',
            'product' => 'p.name',
            'ctime' => 't.ctime'
        ];

        $sortField = $sortFieldMap[$sortBy] ?? 't.ctime';
        $queryBuilder->orderBy($sortField, $sortDirection);

        // Get total count for pagination
        $totalItems = (clone $queryBuilder)
            ->select('COUNT(DISTINCT t.uuid)')
            ->getQuery()
            ->getSingleScalarResult();

        // Get paginated results
        $tasks = $queryBuilder
            ->distinct()
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $totalPages = ceil($totalItems / $limit);

        // Calculate pagination range
        $paginationRange = $this->calculatePaginationRange($page, $totalPages);

        // Check if there are any available order positions (not assigned to tasks)
        $availableOrderPositionsCount = $entityManager->createQueryBuilder()
            ->select('COUNT(op.uuid)')
            ->from('App\\Entity\\OrderPosition', 'op')
            ->where('op.user_id = :user')
            ->andWhere('op.task_id IS NULL')
            ->setParameter('user', $this->getUser())
            ->getQuery()
            ->getSingleScalarResult();

        // Get lasers that have tasks for filter
        $laserQuery = $entityManager->createQueryBuilder()
            ->select('DISTINCT l')
            ->from('App\\Entity\\Laser', 'l')
            ->innerJoin('App\\Entity\\Grid', 'g', 'WITH', 'g.laser_id = l')
            ->innerJoin('App\\Entity\\Task', 't', 'WITH', 't.grid_id = g')
            ->where('l.user_id = :user')
            ->andWhere('t.user_id = :user')
            ->setParameter('user', $this->getUser())
            ->orderBy('l.name', 'ASC');

        $lasers = $laserQuery->getQuery()->getResult();

        return $this->render('task/index.html.twig', [
            'tasks' => $tasks,
            'statuses' => TaskStatuses::cases(),
            'lasers' => $lasers,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'limit' => $limit,
            'allowed_limits' => $allowedLimits,
            'pagination_range' => $paginationRange,
            'start_item' => $offset + 1,
            'end_item' => min($offset + $limit, $totalItems),
            'task_service' => $this->taskService,
            'has_available_order_positions' => $availableOrderPositionsCount > 0,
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

    /**
     * Bereinigt einen Dateinamen-Bestandteil von ungültigen Zeichen (Windows/FTPS/WebDAV).
     */
    private function sanitizeFilenameSegment(string $name): string
    {
        return trim(preg_replace('/[\/\\\\:*?"<>|]+/', '-', $name), ' -');
    }

    #[Route('/new', name: 'app_task_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        // Check if the user has an active subscription and hasn't reached their engravings limit
        $this->denyAccessUnlessGranted(SubscriptionVoter::CREATE_TASK);

        $task = new Task();
        $task->setStatus(TaskStatuses::ToProcess);
        $task->setUserId($this->getUser());

        $form = $this->createForm(TaskType::class, $task);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedOrderPositionIds = $request->request->all('order_positions') ?? [];
            $orderPositionRepository = $entityManager->getRepository(OrderPosition::class);

            // Grid aus dem Task holen
            $grid = $task->getGridId();

            if (!$grid) {
                $this->addFlash('error', $this->translator->trans('task.flash.no_grid_selected', [], 'task'));
                return $this->redirectToRoute('app_task_new', [], Response::HTTP_SEE_OTHER);
            }

            // Sammle alle gültigen OrderPositions
            $orderPositions = [];
            foreach ($selectedOrderPositionIds as $positionId) {
                $orderPosition = $orderPositionRepository->find($positionId);
                if ($orderPosition === null) {
                    continue;
                }
                if ($orderPosition->getUserId() !== $this->getUser()) {
                    continue;
                }
                $orderPositions[] = $orderPosition;
            }

            if (empty($orderPositions)) {
                $this->addFlash('error', $this->translator->trans('task.flash.no_positions_selected', [], 'task'));
                return $this->redirectToRoute('app_task_new', [], Response::HTTP_SEE_OTHER);
            }

            // Verwende TaskService für automatische Aufteilung
            $createdTasks = $this->taskService->createTasksWithAutoSplit($this->getUser(), $grid, $orderPositions);

            // Erfolgsmeldung basierend auf Anzahl erstellter Tasks
            if (count($createdTasks) === 1) {
                $this->addFlash('success',
                    $this->translator->trans('task.flash.task_created_successfully', [], 'task'));
            } else {
                $this->addFlash('success', $this->translator->trans('task.flash.tasks_created_with_auto_split', [
                    '%count%' => count($createdTasks),
                    '%total_positions%' => count($orderPositions)
                ], 'task'));
            }

            return $this->redirectToRoute('app_task_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('task/new.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{uuid}', name: 'app_task_show', methods: ['GET'], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function show(string $uuid, TaskRepository $taskRepository): Response
    {
        $task = $taskRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$task) {
            throw $this->createNotFoundException('Task not found');
        }

        // Check if the user is the owner of the task
        $this->denyAccessUnlessGranted('view', $task);

        return $this->render('task/show.html.twig', [
            'task' => $task,
        ]);
    }

    #[Route('/{uuid}/edit', name: 'app_task_edit', methods: [
        'GET',
        'POST'
    ], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function edit(
        string $uuid,
        Request $request,
        TaskRepository $taskRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $task = $taskRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$task) {
            throw $this->createNotFoundException('Task not found');
        }

        // Check if the user is the owner of the task
        $this->denyAccessUnlessGranted('edit', $task);

        $form = $this->createForm(TaskType::class, $task);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Remove all order positions and update order statuses using TaskService
            $this->taskService->removeAllOrderPositionsFromTask($task);
            $selectedOrderPositionIds = $request->request->all('order_positions') ?? [];
            $orderPositionRepository = $entityManager->getRepository(OrderPosition::class);

            // Grid aus dem Task holen
            $grid = $task->getGridId();

            if (!$grid) {
                $this->addFlash('error', $this->translator->trans('task.flash.no_grid_selected', [], 'task'));
                return $this->render('task/edit.html.twig', [
                    'task' => $task,
                    'form' => $form,
                    'task_service' => $this->taskService,
                ]);
            }

            // Sammle alle gültigen OrderPositions
            $orderPositions = [];
            foreach ($selectedOrderPositionIds as $positionId) {
                $orderPosition = $orderPositionRepository->find($positionId);
                if ($orderPosition === null) {
                    continue;
                }
                if ($orderPosition->getUserId() !== $this->getUser()) {
                    continue;
                }
                $orderPositions[] = $orderPosition;
            }

            // Berechne maximale Kapazität für diese eine Task-Bearbeitung
            $maxPositions = $grid->getColumnsMax() * $grid->getRowsMax();

            if (count($orderPositions) > $maxPositions) {
                // Bei Task-Bearbeitung: Warnung anzeigen und nur die ersten Positionen verwenden
                $orderPositions = array_slice($orderPositions, 0, $maxPositions);
                $this->addFlash('warning', $this->translator->trans('task.flash.positions_limited_in_edit', [
                    '%max_positions%' => $maxPositions,
                    '%total_selected%' => count($selectedOrderPositionIds)
                ], 'task'));
            }

            // Füge die Positionen zur bestehenden Task hinzu
            foreach ($orderPositions as $orderPosition) {
                $task->addOrderPosition($orderPosition);
                $entityManager->persist($orderPosition);
            }

            $entityManager->persist($task);
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('task.flash.task_saved_successfully', [], 'task'));
            return $this->redirectToRoute('app_task_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('task/edit.html.twig', [
            'task' => $task,
            'form' => $form,
            'task_service' => $this->taskService,
        ]);
    }

    #[Route('/{uuid}', name: 'app_task_delete', methods: ['POST'], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function delete(
        string $uuid,
        Request $request,
        TaskRepository $taskRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $task = $taskRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$task) {
            throw $this->createNotFoundException('Task not found');
        }

        // Check if the user is the owner of the task
        $this->denyAccessUnlessGranted('delete', $task);

        if (!$this->taskService->isTaskDeletable($task)) {
            $this->addFlash('error', 'Task cannot be deleted.');
            return $this->redirectToRoute('app_task_index');
        }

        if ($this->isCsrfTokenValid('delete' . $task->getUuid(), $request->request->get('_token'))) {
            // Remove all order positions from the task and update order statuses using TaskService
            $this->taskService->removeAllOrderPositionsFromTask($task);

            // Remove the task itself
            $entityManager->remove($task);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_task_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{uuid}/download/{side}', name: 'app_task_download', methods: ['GET'], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function downloadSvg(
        string $uuid,
        EntityManagerInterface $entityManager,
        Request $request,
        TaskRepository $taskRepository,
        int $side = 1
    ): Response {
        $task = $taskRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$task) {
            throw $this->createNotFoundException('Task not found');
        }

        // Check if the user is the owner of the task
        $this->denyAccessUnlessGranted('view', $task);

        $isPreview = $request->query->getBoolean('preview');

        // Check if the user has an active subscription and hasn't reached their engravings limit
        if (!$isPreview) {
            $this->denyAccessUnlessGranted(SubscriptionVoter::PROCESS_TASK, $task);
        }

        // Immer SVG-Generierung verwenden (PRN wird jetzt über "An Laser senden" bereitgestellt)
        $svgContent = $this->documentGenerationService->generateTaskSvg($task, $side, $isPreview);

        if (!$isPreview) {
            $task->setStatus(TaskStatuses::Processed);
            $entityManager->flush();
        }

        $grid = $task->getGridId();
        $gridName = $grid ? $this->sanitizeFilenameSegment($grid->getName()) : $this->translator->trans(
            'task.file.laser_job',
            [],
            'task'
        );

        $filename = sprintf('%s - %s%s - %s - %s %d.svg',
            $task->getCtime()->format('d.m.Y'),
            ($isPreview ? $this->translator->trans('task.file.preview', [], 'task') . ' ' : ''),
            $gridName,
            $task->getTaskNumber(),
            $this->translator->trans('task.file.page', [], 'task'),
            $side
        );

        return new Response($svgContent, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => sprintf(
                'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                $filename,
                rawurlencode($filename)
            )
        ]);
    }

    #[Route('/{uuid}/download-all', name: 'app_task_download_all', methods: ['GET'], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function downloadAllSvgs(
        string $uuid,
        EntityManagerInterface $entityManager,
        Request $request,
        TaskRepository $taskRepository
    ): Response {
        $task = $taskRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$task) {
            throw $this->createNotFoundException('Task not found');
        }

        // Check if the user is the owner of the task
        $this->denyAccessUnlessGranted('view', $task);

        // Check if the user has an active subscription and hasn't reached their engravings limit
        if (!$request->query->getBoolean('preview')) {
            $this->denyAccessUnlessGranted(SubscriptionVoter::PROCESS_TASK, $task);
        }

        $isPreview = $request->query->getBoolean('preview');

        // Immer SVG-Generierung verwenden (PRN wird jetzt über "An Laser senden" bereitgestellt)
        $svgContents = $this->documentGenerationService->generateAllTaskSvgs($task, $isPreview);

        $task->setStatus(TaskStatuses::Processed);
        $entityManager->flush();

        $grid = $task->getGridId();
        $gridName = $grid ? $this->sanitizeFilenameSegment($grid->getName()) : $this->translator->trans(
            'task.file.laser_job',
            [],
            'task'
        );

        // Wenn es nur eine SVG-Datei gibt, diese direkt zurückgeben
        if (count($svgContents) === 1) {
            $side = array_key_first($svgContents);
            $svgContent = $svgContents[$side];

            $filename = sprintf('%s - %s%s - %s - %s %d.svg',
                $task->getCtime()->format('d.m.Y'),
                ($isPreview ? $this->translator->trans('task.file.preview', [], 'task') . ' ' : ''),
                $gridName,
                $task->getTaskNumber(),
                $this->translator->trans('task.file.page', [], 'task'),
                $side
            );

            $response = new Response($svgContent);
            $response->headers->set('Content-Type', 'image/svg+xml');
            $response->headers->set('Content-Disposition', sprintf(
                'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                $filename,
                rawurlencode($filename)
            ));

            return $response;
        }

        // Ansonsten ZIP-Datei erstellen für mehrere SVGs
        $zipFilename = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($zipFilename, ZipArchive::CREATE);

        foreach ($svgContents as $side => $svgContent) {
            $filename = sprintf('%s - %s%s - %s - %s %d.svg',
                $task->getCtime()->format('d.m.Y'),
                ($isPreview ? $this->translator->trans('task.file.preview', [], 'task') . ' ' : ''),
                $gridName,
                $task->getTaskNumber(),
                $this->translator->trans('task.file.page', [], 'task'),
                $side
            );
            $zip->addFromString($filename, $svgContent);
        }

        $zip->close();

        // ZIP-Datei zurückgeben
        $response = new Response(file_get_contents($zipFilename));
        $response->headers->set('Content-Type', 'application/zip');
        $filename = sprintf('%s - %s - %s.zip',
            $task->getCtime()->format('d.m.Y'),
            $gridName,
            $task->getTaskNumber()
        );

        $response->headers->set('Content-Disposition', sprintf(
            'attachment; filename="%s"; filename*=UTF-8\'\'%s',
            $filename,
            rawurlencode($filename)
        ));

        // Temporäre Datei löschen
        unlink($zipFilename);

        return $response;
    }

    #[Route('/{uuid}/downloadDocketPdf', name: 'app_task_download_docket_pdf', methods: ['GET'], options: ['expose' => true], requirements: ['uuid' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function downloadDocketPdf(
        string $uuid,
        TaskRepository $taskRepository,
        EntityManagerInterface $entityManager,
        Request $request
    ): Response {
        $task = $taskRepository->findOneByUuidAndUser($uuid, $this->getUser());

        if (!$task) {
            throw $this->createNotFoundException('Task not found');
        }

        // Check if the user is the owner of the task
        $this->denyAccessUnlessGranted('view', $task);

        // Check if the user has an active subscription and hasn't reached their engravings limit
        $this->denyAccessUnlessGranted(SubscriptionVoter::PROCESS_TASK, $task);

        $pdfContent = $this->documentGenerationService->generateDocketPdf($task);

        $taskNumber = $task->getTaskNumber() ?: $task->getUuid();
        $filename = sprintf('%s - %s - %s.pdf',
            $task->getCtime()->format('d.m.Y'),
            $this->translator->trans('task.file.docket', [], 'task'),
            $taskNumber
        );

        return new Response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf(
                'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                $filename,
                rawurlencode($filename)
            )
        ]);
    }
}