<?php

namespace App\Controller\Api;

use App\Dto\Api\JobListResponseDto;
use App\Entity\OrderImportJob;
use App\Message\ProcessJsonOrderImportMessage;
use App\Repository\OrderImportJobRepository;
use App\Service\OrderImportService;
use App\Service\UuidService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/order/import')]
class OrderImportApiController extends AbstractController
{
    public function __construct(
        private OrderImportService $orderImportService,
        private MessageBusInterface $messageBus,
        private EntityManagerInterface $entityManager,
        private UuidService $uuidService,
        private LoggerInterface $logger
    ) {
    }


    #[Route('/batch', name: 'api_order_import_batch', methods: ['POST'])]
    #[OA\Post(
        path: '/api/order/import/batch',
        summary: 'Import von Bestellungen (Batch)',
        description: 'Importiert eine oder mehrere Bestellungen mit Personalisierungselementen. Verwendet automatisch asynchrone Verarbeitung für mehr als 10 Bestellungen.',
        tags: ['Order Import']
    )]
    #[OA\RequestBody(
        description: 'JSON-Daten mit Bestellungen zum Import',
        required: true,
        content: new OA\JsonContent(
            ref: '#/components/schemas/OrderImportRequest'
        )
    )]
    #[OA\Parameter(
        name: 'strategy',
        description: 'Import-Strategie für existierende Bestellungen',
        in: 'query',
        required: false,
        schema: new OA\Schema(
            type: 'string',
            enum: ['replace', 'skip'],
            default: 'replace'
        )
    )]
    #[OA\Parameter(
        name: 'batch_size',
        description: 'Anzahl der Bestellungen pro Batch bei der Verarbeitung',
        in: 'query',
        required: false,
        schema: new OA\Schema(
            type: 'integer',
            minimum: 1,
            maximum: 100,
            default: 10
        )
    )]
    #[OA\Parameter(
        name: 'async',
        description: 'Erzwingt asynchrone Verarbeitung (auto = automatisch bei >10 Bestellungen)',
        in: 'query',
        required: false,
        schema: new OA\Schema(
            type: 'string',
            enum: ['auto', 'true', 'false'],
            default: 'auto'
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Synchroner Import erfolgreich abgeschlossen',
        content: new OA\JsonContent(ref: '#/components/schemas/ImportResponse')
    )]
    #[OA\Response(
        response: 202,
        description: 'Asynchroner Import gestartet',
        content: new OA\JsonContent(ref: '#/components/schemas/AsyncImportResponse')
    )]
    #[OA\Response(
        response: 207,
        description: 'Import teilweise erfolgreich (mit Fehlern)',
        content: new OA\JsonContent(ref: '#/components/schemas/ImportResponse')
    )]
    #[OA\Response(
        response: 400,
        description: 'Ungültige Eingabedaten',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    #[OA\Response(
        response: 401,
        description: 'Authentifizierung erforderlich',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    #[OA\Response(
        response: 500,
        description: 'Interner Server-Fehler',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    public function importBatch(Request $request): JsonResponse
    {
        $user = $this->getUser();

        // User is automatically authenticated via API token
        if (!$user) {
            $errorResponse = new \App\Dto\Api\ErrorResponseDto(
                'authentication_required',
                'Authentication required'
            );
            return $this->json($errorResponse, 401);
        }

        $content = $request->getContent();
        if (empty($content)) {
            $errorResponse = new \App\Dto\Api\ErrorResponseDto(
                'empty_request_body',
                'Empty request body'
            );
            return $this->json($errorResponse, 400);
        }

        try {
            $data = json_decode($content, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return $this->json([
                    'error' => 'Invalid JSON format',
                    'details' => json_last_error_msg()
                ], 400);
            }

            // Parse options from query parameters
            $options = [
                'strategy' => $request->query->get('strategy', 'replace'),
                'batch_size' => (int)$request->query->get('batch_size', 10)
            ];

            // Validate strategy
            if (!in_array($options['strategy'], ['replace', 'skip'])) {
                return $this->json(['error' => 'Invalid strategy. Use "replace" or "skip"'], 400);
            }

            // Check if async processing should be used (for larger imports)
            $orderCount = count($data['orders'] ?? []);
            $useAsync = $request->query->get('async', 'auto');

            // Auto-decide: Use async for imports with more than 10 orders
            if ($useAsync === 'auto') {
                $useAsync = $orderCount > 10;
            } else {
                $useAsync = filter_var($useAsync, FILTER_VALIDATE_BOOLEAN);
            }

            if ($useAsync) {
                // Create import job for tracking
                $job = new OrderImportJob();
                $job->setUuid($this->uuidService->generateUuid());
                $job->setUser($user);
                $job->setFilename('api-import-' . date('Y-m-d-H-i-s') . '.json');
                $job->setImportStrategy($options['strategy']);
                $job->setStatus(OrderImportJob::STATUS_PENDING);

                $this->entityManager->persist($job);
                $this->entityManager->flush();

                // Dispatch to message queue
                $message = new ProcessJsonOrderImportMessage(
                    $data,
                    $user->getUuid(),
                    'json_import',  // Changed from 'api' to 'json_import'
                    $options,
                    $job->getUuid()
                );

                $this->messageBus->dispatch($message);

                $response = new \App\Dto\Api\AsyncImportResponseDto(
                    $job->getUuid(),
                    'pending',
                    '/api/order/import/status/' . $job->getUuid(),
                    sprintf('Import job created successfully. Processing %d orders...', $orderCount)
                );

                return $this->json($response, 202); // 202 Accepted for async processing
            }

            // Synchronous processing for smaller imports
            $result = $this->orderImportService->importFromJson($data, $user, 'json_import', $options);

            $statistics = new \App\Dto\Api\ImportStatisticsDto(
                $result->getTotalProcessed(),
                $result->getImportedCount(),
                $result->getUpdatedCount(),
                $result->getSkippedCount(),
                $result->getPositionCount(),
                $result->getErrorCount()
            );

            $response = new \App\Dto\Api\ImportResponseDto(
                !$result->hasErrors(),
                $statistics,
                $result->getGeneralErrors()
            );

            $statusCode = $result->hasErrors() ? 207 : 200; // 207 Multi-Status for partial success

            return $this->json($response, $statusCode);
        } catch (\Exception $e) {
            $this->logger->error('API order import failed', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return $this->json([
                'error' => 'Internal server error',
                'message' => 'Order import failed. Please check your data and try again.'
            ], 500);
        }
    }

    #[Route('/single', name: 'api_order_import_single', methods: ['POST'])]
    #[OA\Post(
        path: '/api/order/import/single',
        summary: 'Import einer einzelnen Bestellung',
        description: 'Importiert eine einzelne Bestellung synchron. Ideal für Live-Integrationen.',
        tags: ['Order Import']
    )]
    #[OA\RequestBody(
        description: 'JSON-Daten einer einzelnen Bestellung',
        required: true,
        content: new OA\JsonContent(
            ref: '#/components/schemas/Order'
        )
    )]
    #[OA\Parameter(
        name: 'strategy',
        description: 'Import-Strategie für existierende Bestellung',
        in: 'query',
        required: false,
        schema: new OA\Schema(
            type: 'string',
            enum: ['replace', 'skip'],
            default: 'replace'
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Import erfolgreich abgeschlossen',
        content: new OA\JsonContent(ref: '#/components/schemas/ImportResponse')
    )]
    #[OA\Response(
        response: 400,
        description: 'Ungültige Eingabedaten oder Import-Fehler',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    #[OA\Response(
        response: 401,
        description: 'Authentifizierung erforderlich',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    #[OA\Response(
        response: 500,
        description: 'Interner Server-Fehler',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    public function importSingle(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->json(['error' => 'Authentication required'], 401);
        }

        $content = $request->getContent();
        if (empty($content)) {
            return $this->json(['error' => 'Empty request body'], 400);
        }

        try {
            $orderData = json_decode($content, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return $this->json([
                    'error' => 'Invalid JSON format',
                    'details' => json_last_error_msg()
                ], 400);
            }

            $options = [
                'strategy' => $request->query->get('strategy', 'replace')
            ];

            $result = $this->orderImportService->importSingleOrder($orderData, $user, $options);

            $statistics = new \App\Dto\Api\ImportStatisticsDto(
                1, // total_processed for single order
                $result->getImportedCount(),
                $result->getUpdatedCount(),
                $result->getSkippedCount(),
                $result->getPositionCount(),
                $result->getErrorCount()
            );

            $response = new \App\Dto\Api\ImportResponseDto(
                !$result->hasErrors(),
                $statistics,
                $result->getErrors()
            );

            $statusCode = $result->hasErrors() ? 400 : 200;

            return $this->json($response, $statusCode);
        } catch (\Exception $e) {
            $this->logger->error('API single order import failed', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage()
            ]);

            return $this->json([
                'error' => 'Internal server error',
                'message' => 'Order import failed. Please check your data and try again.'
            ], 500);
        }
    }

    #[Route('/validate', name: 'api_order_import_validate', methods: ['POST'])]
    #[OA\Post(
        path: '/api/order/import/validate',
        summary: 'JSON-Struktur validieren',
        description: 'Validiert die JSON-Struktur ohne Import durchzuführen. Keine Authentifizierung erforderlich.',
        tags: ['Validation']
    )]
    #[OA\RequestBody(
        description: 'JSON-Daten zur Validierung',
        required: true,
        content: new OA\JsonContent(
            ref: '#/components/schemas/OrderImportRequest'
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Validierungs-Ergebnis',
        content: new OA\JsonContent(ref: '#/components/schemas/ValidationResponse')
    )]
    #[OA\Response(
        response: 400,
        description: 'Ungültige Eingabedaten',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    public function validateJson(Request $request): JsonResponse
    {
        $content = $request->getContent();
        if (empty($content)) {
            return $this->json(['error' => 'Empty request body'], 400);
        }

        try {
            $data = json_decode($content, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                $response = new \App\Dto\Api\ValidationResponseDto(
                    false,
                    ['Invalid JSON format: ' . json_last_error_msg()]
                );
                return $this->json($response, 200);
            }

            // Create a temporary service instance just for validation
            $reflection = new \ReflectionClass($this->orderImportService);
            $method = $reflection->getMethod('validateJsonStructure');
            $method->setAccessible(true);

            $validationResult = $method->invokeArgs($this->orderImportService, [$data]);

            $response = new \App\Dto\Api\ValidationResponseDto(
                $validationResult->isValid(),
                $validationResult->getErrors()
            );

            return $this->json($response);
        } catch (\Exception $e) {
            $response = new \App\Dto\Api\ValidationResponseDto(
                false,
                ['Validation failed: ' . $e->getMessage()]
            );
            return $this->json($response);
        }
    }

    #[Route('/status/{jobId}', name: 'api_order_import_status', methods: ['GET'])]
    #[OA\Get(
        path: '/api/order/import/status/{jobId}',
        summary: 'Status eines Import-Jobs abrufen',
        description: 'Ruft den aktuellen Status und die Statistiken eines asynchronen Import-Jobs ab.',
        tags: ['Job Management']
    )]
    #[OA\Parameter(
        name: 'jobId',
        description: 'UUID des Import-Jobs',
        in: 'path',
        required: true,
        schema: new OA\Schema(
            type: 'string',
            format: 'uuid',
            example: '550e8400-e29b-41d4-a716-446655440000'
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Job-Status erfolgreich abgerufen',
        content: new OA\JsonContent(ref: '#/components/schemas/JobStatusResponse')
    )]
    #[OA\Response(
        response: 401,
        description: 'Authentifizierung erforderlich',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    #[OA\Response(
        response: 404,
        description: 'Job nicht gefunden',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    public function getImportStatus(
        string $jobId,
        OrderImportJobRepository $jobRepository,
        Request $request
    ): JsonResponse {
        // Handle OPTIONS requests for CORS preflight
        if ($request->getMethod() === 'OPTIONS') {
            return new JsonResponse(null, 200);
        }

        $user = $this->getUser();

        // User is automatically authenticated via API token
        if (!$user) {
            return $this->json(['error' => 'Authentication required'], 401);
        }

        $job = $jobRepository->findOneBy(['uuid' => $jobId, 'user' => $user]);
        if (!$job) {
            return $this->json(['error' => 'Job not found'], 404);
        }

        // Convert import stats array to ImportStatisticsDto if available
        $importStats = null;
        if ($job->getImportStats()) {
            $stats = $job->getImportStats();
            $importStats = new \App\Dto\Api\ImportStatisticsDto(
                $stats['total_processed'] ?? 0,
                $stats['imported'] ?? 0,
                $stats['updated'] ?? 0,
                $stats['skipped'] ?? 0,
                $stats['positions_created'] ?? 0,
                $stats['errors'] ?? 0
            );
        }

        $response = new \App\Dto\Api\JobStatusResponseDto(
            $job->getUuid(),
            $job->getStatus(),
            $job->getFilename(),
            $job->getImportStrategy(),
            $job->getCreatedAt()?->format('c'),
            $job->getStartedAt()?->format('c'),
            $job->getCompletedAt()?->format('c'),
            $job->getErrorMessage(),
            $importStats
        );

        return $this->json($response);
    }

    #[Route('/jobs', name: 'api_order_import_jobs', methods: ['GET'])]
    #[OA\Get(
        path: '/api/order/import/jobs',
        summary: 'Import-Jobs auflisten',
        description: 'Ruft eine Liste aller Import-Jobs des authentifizierten Benutzers ab. Unterstützt Filterung und Paginierung.',
        tags: ['Job Management']
    )]
    #[OA\Parameter(
        name: 'status',
        description: 'Filtert Jobs nach Status',
        in: 'query',
        required: false,
        schema: new OA\Schema(
            type: 'string',
            enum: ['pending', 'running', 'completed', 'failed']
        )
    )]
    #[OA\Parameter(
        name: 'limit',
        description: 'Anzahl der zurückzugebenden Jobs (max. 100)',
        in: 'query',
        required: false,
        schema: new OA\Schema(
            type: 'integer',
            minimum: 1,
            maximum: 100,
            default: 20
        )
    )]
    #[OA\Parameter(
        name: 'offset',
        description: 'Anzahl der zu überspringenden Jobs',
        in: 'query',
        required: false,
        schema: new OA\Schema(
            type: 'integer',
            minimum: 0,
            default: 0
        )
    )]
    #[OA\Response(
        response: 200,
        description: 'Job-Liste erfolgreich abgerufen',
        content: new OA\JsonContent(ref: '#/components/schemas/JobListResponse')
    )]
    #[OA\Response(
        response: 401,
        description: 'Authentifizierung erforderlich',
        content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')
    )]
    public function getImportJobs(
        Request $request,
        OrderImportJobRepository $jobRepository
    ): JsonResponse {
        $user = $this->getUser();

        if (!$user) {
            return $this->json(['error' => 'Authentication required'], 401);
        }

        // Parse query parameters
        $status = $request->query->get('status');
        $limit = max(1, min(100, (int)$request->query->get('limit', 20)));
        $offset = max(0, (int)$request->query->get('offset', 0));

        // Build criteria for filtering
        $criteria = ['user' => $user];
        if ($status && in_array($status, ['pending', 'running', 'completed', 'failed'])) {
            $criteria['status'] = $status;
        }

        // Get total count (for all jobs of this user)
        $totalCount = $jobRepository->count(['user' => $user]);

        // Get filtered count
        $filteredCount = $jobRepository->count($criteria);

        // Get jobs with pagination
        $jobs = $jobRepository->findBy(
            $criteria,
            ['createdAt' => 'DESC'], // Order by creation date, newest first
            $limit,
            $offset
        );

        // Transform jobs to JobStatusResponseDto objects
        $jobsData = array_map(function (OrderImportJob $job) {
            // Convert import stats array to ImportStatisticsDto if available
            $importStats = null;
            if ($job->getImportStats()) {
                $stats = $job->getImportStats();
                $importStats = new \App\Dto\Api\ImportStatisticsDto(
                    $stats['total_processed'] ?? 0,
                    $stats['imported'] ?? 0,
                    $stats['updated'] ?? 0,
                    $stats['skipped'] ?? 0,
                    $stats['positions_created'] ?? 0,
                    $stats['errors'] ?? 0
                );
            }

            return new \App\Dto\Api\JobStatusResponseDto(
                $job->getUuid(),
                $job->getStatus(),
                $job->getFilename(),
                $job->getImportStrategy(),
                $job->getCreatedAt()?->format('c'),
                $job->getStartedAt()?->format('c'),
                $job->getCompletedAt()?->format('c'),
                $job->getErrorMessage(),
                $importStats
            );
        }, $jobs);

        $response = new \App\Dto\Api\JobListResponseDto(
            $jobsData,
            $totalCount,
            $filteredCount,
            $limit,
            $offset,
            ($offset + count($jobs)) < $filteredCount
        );

        return $this->json($response);
    }

}
