<?php

namespace App\Controller\Api;

use App\Entity\Task;
use App\Repository\TaskRepository;
use App\Service\EpilogPrintService;
use App\Security\ApiTokenAuthenticator;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use ZipArchive;

#[Route('/api/v1/task', name: 'api_task_epilog_')]
class TaskEpilogApiController extends AbstractController
{
    private TaskRepository $taskRepository;
    private EpilogPrintService $epilogPrintService;

    public function __construct(
        TaskRepository $taskRepository,
        EpilogPrintService $epilogPrintService
    ) {
        $this->taskRepository = $taskRepository;
        $this->epilogPrintService = $epilogPrintService;
    }

    /**
     * Get Epilog laser information for a task
     */
    #[OA\Get(
        path: '/api/v1/task/{taskId}/epilog-info',
        summary: 'Get Epilog laser information for a task',
        tags: ['Epilog']
    )]
    #[Route('/{taskId}/epilog-info', name: 'info', methods: ['GET'])]
    public function getEpilogInfo(string $taskId): JsonResponse
    {
        $user = $this->getUser();
        
        // User is automatically authenticated via API token
        if (!$user) {
            throw new NotFoundHttpException('Authentication required');
        }

        $task = $this->taskRepository->findOneByUuidAndUser($taskId, $user);

        if (!$task) {
            throw new NotFoundHttpException('Task not found');
        }

        // Get grid and laser information
        $grid = $task->getGridId();
        if (!$grid) {
            throw new BadRequestHttpException('Task has no grid assigned');
        }

        $laser = $grid->getLaserId();
        if (!$laser) {
            throw new BadRequestHttpException('Grid has no laser assigned');
        }

        // Check if it's an Epilog laser
        if (!EpilogPrintService::isEpilogLaser($laser)) {
            throw new BadRequestHttpException('Task is not assigned to an Epilog laser');
        }

        // Check if IP address is configured
        if (!$laser->getIpAddress()) {
            throw new BadRequestHttpException('Epilog laser has no IP address configured');
        }

        // Check if model is configured
        if (!$laser->getModel()) {
            throw new BadRequestHttpException('Epilog laser has no model configured');
        }

        // Determine available sides
        $maxSides = 1;
        foreach ($task->getOrderPositions() as $orderPosition) {
            $product = $orderPosition->getProductId();
            if ($product && $product->getSides() > $maxSides) {
                $maxSides = $product->getSides();
            }
        }

        $sides = range(1, $maxSides);

        // Build download URLs
        $downloadUrls = [];
        foreach ($sides as $side) {
            $downloadUrls[(string)$side] = $this->generateUrl('api_task_epilog_download', [
                'taskId' => $taskId,
                'side' => $side
            ], 0);
        }

        if ($maxSides > 1) {
            $downloadUrls['all'] = $this->generateUrl('api_task_epilog_download', [
                'taskId' => $taskId,
                'side' => 'all'
            ], 0);
        }

        return new JsonResponse([
            'taskId' => $taskId,
            'laserIp' => $laser->getIpAddress(),
            'laserModel' => $laser->getModel(),
            'manufacturer' => $laser->getManufacturer(),
            'firmwareVersion' => $laser->getFirmwareVersion() ?: '1.1.1.4',
            'sides' => $sides,
            'downloadUrls' => $downloadUrls
        ]);
    }

    /**
     * Download PRN file(s) for a task
     */
    #[OA\Get(
        path: '/api/v1/task/{taskId}/epilog-download',
        summary: 'Download PRN file(s) for a task',
        tags: ['Epilog']
    )]
    #[Route('/{taskId}/epilog-download', name: 'download', methods: ['GET'])]
    public function downloadEpilogFile(string $taskId, Request $request): Response
    {
        $user = $this->getUser();

        // User is automatically authenticated via API token
        if (!$user) {
            throw new NotFoundHttpException('Authentication required');
        }

        $task = $this->taskRepository->findOneByUuidAndUser($taskId, $user);

        if (!$task) {
            throw new NotFoundHttpException('Task not found');
        }

        $side = $request->query->get('side', '1');

        // Check if requesting all sides
        if ($side === 'all') {
            return $this->downloadAllSides($task);
        }

        // Validate side number
        if (!is_numeric($side) || $side < 1) {
            throw new BadRequestHttpException('Invalid side parameter');
        }

        $sideNumber = (int)$side;

        try {
            // Generate PRN for specific side
            $result = $this->epilogPrintService->generatePrnForTask($task, $sideNumber, false);

            return new Response($result['content'], 200, [
                'Content-Type' => $result['contentType'],
                'Content-Disposition' => sprintf(
                    'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                    $result['filename'],
                    rawurlencode($result['filename'])
                )
            ]);
        } catch (\Exception $e) {
            throw new BadRequestHttpException('Failed to generate PRN file: ' . $e->getMessage());
        }
    }

    /**
     * Download all PRN files as ZIP
     */
    private function downloadAllSides(Task $task): Response
    {
        try {
            $fileContents = $this->epilogPrintService->generateAllPrnsForTask($task, false);

            if (empty($fileContents)) {
                throw new BadRequestHttpException('No PRN files generated');
            }

            // If only one file, return it directly
            if (count($fileContents) === 1) {
                $fileData = reset($fileContents);
                return new Response($fileData['content'], 200, [
                    'Content-Type' => $fileData['contentType'],
                    'Content-Disposition' => sprintf(
                        'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                        $fileData['filename'],
                        rawurlencode($fileData['filename'])
                    )
                ]);
            }

            // Create ZIP file for multiple files
            $zipFilename = tempnam(sys_get_temp_dir(), 'prn_');
            $zip = new ZipArchive();

            if ($zip->open($zipFilename, ZipArchive::CREATE) !== true) {
                throw new \RuntimeException('Cannot create ZIP file');
            }

            foreach ($fileContents as $side => $fileData) {
                $zip->addFromString($fileData['filename'], $fileData['content']);
            }

            $zip->close();

            // Read ZIP content
            $zipContent = file_get_contents($zipFilename);
            unlink($zipFilename);

            $taskNumber = $task->getTaskNumber() ?: $task->getUuid();
            $filename = sprintf(
                '%s_task_%s_all_sides.zip',
                $task->getCtime()->format('Y-m-d'),
                $taskNumber
            );

            return new Response($zipContent, 200, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => sprintf(
                    'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                    $filename,
                    rawurlencode($filename)
                )
            ]);
        } catch (\Exception $e) {
            throw new BadRequestHttpException('Failed to generate PRN files: ' . $e->getMessage());
        }
    }
}
