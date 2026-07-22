<?php

namespace App\Service;

use App\Entity\Color;
use App\Entity\Laser;
use App\Entity\Task;
use App\Entity\User;
use App\Repository\ColorRepository;
use App\Service\Epilog\EpilogConfigFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class EpilogPrintService
{
    private DocumentGenerationService $documentGenerationService;
    private ColorRepository $colorRepository;
    private LoggerInterface $logger;
    private TranslatorInterface $translator;
    private string $epilogServerUrl;
    private EpilogConfigFactory $configFactory;

    public function __construct(
        DocumentGenerationService $documentGenerationService,
        ColorRepository $colorRepository,
        LoggerInterface $logger,
        TranslatorInterface $translator,
        EpilogConfigFactory $configFactory
    ) {
        $this->documentGenerationService = $documentGenerationService;
        $this->colorRepository = $colorRepository;
        $this->logger = $logger;
        $this->translator = $translator;
        $this->configFactory = $configFactory;
        $this->epilogServerUrl = $_ENV['EPILOG_SERVER_URL'] ?? 'http://localhost:3002';
    }

    /**
     * Generiert eine PRN-Datei für einen Epilog Laser
     *
     * @param Task $task
     * @param int $side
     * @param bool $isPreview
     * @return array ['content' => string, 'filename' => string, 'contentType' => string]
     */
    public function generatePrnForTask(Task $task, int $side = 1, bool $isPreview = false): array
    {
        // SVG generieren
        $svgContent = $this->documentGenerationService->generateTaskSvg($task, $side, $isPreview);

        // Laser und User aus Task holen
        $grid = $task->getGridId();
        if (!$grid) {
            throw new RuntimeException($this->translator->trans('epilog.error.no_grid_assigned', [], 'epilog'));
        }

        $laser = $grid->getLaserId();
        if (!$laser) {
            throw new RuntimeException($this->translator->trans('epilog.error.no_laser_assigned', [], 'epilog'));
        }

        $user = $grid->getUserId();
        if (!$user) {
            throw new RuntimeException($this->translator->trans('epilog.error.no_user_assigned', [], 'epilog'));
        }

        // JSON-Konfiguration erstellen (mit Seitennummer)
        $jsonConfig = $this->buildEpilogConfig($task, $laser, $user, $svgContent, $side);
        // An Epilog Runner Service senden
        $prnContent = $this->sendToEpilogRunner($svgContent, $jsonConfig, $laser);

        // Dateiname generieren
        $taskNumber = $task->getTaskNumber() ?: $task->getUuid();
        $filename = sprintf(
            '%s_task_%s_side_%d.prn',
            $task->getCtime()->format('Y-m-d'),
            $taskNumber,
            $side
        );

        return [
            'content' => $prnContent,
            'filename' => $filename,
            'contentType' => 'application/octet-stream'
        ];
    }

    /**
     * Generiert PRN-Dateien für alle Seiten eines Tasks
     *
     * @param Task $task
     * @param bool $isPreview
     * @return array Array von PRN-Daten, indiziert nach Seitennummer
     */
    public function generateAllPrnsForTask(Task $task, bool $isPreview = false): array
    {
        $result = [];
        $maxSides = $this->documentGenerationService->getMaxSides($task);

        for ($side = 1; $side <= $maxSides; $side++) {
            try {
                $result[$side] = $this->generatePrnForTask($task, $side, $isPreview);
            } catch (\Exception $e) {
                $this->logger->error($this->translator->trans('epilog.error.prn_generation_error', [], 'epilog'), [
                    'task' => $task->getUuid(),
                    'side' => $side,
                    'error' => $e->getMessage()
                ]);
            }
        }

        return $result;
    }

    /**
     * Generiert eine PRN-Datei für ein Jig
     *
     * @param mixed $grid Grid entity
     * @param mixed $product Product entity
     * @param string $jigColor Jig color code
     * @param string $numberingColor Numbering color code
     * @param float $fontSize Font size for numbering
     * @return array ['content' => string, 'filename' => string, 'contentType' => string]
     */
    public function generatePrnForJig(
        $grid,
        $product,
        string $jigColor = '00',
        string $numberingColor = '00',
        float $fontSize = 10
    ): array {
        // Laser und User aus Grid holen
        $laser = $grid->getLaserId();
        if (!$laser) {
            throw new RuntimeException($this->translator->trans('epilog.error.no_laser_assigned', [], 'epilog'));
        }

        $user = $grid->getUserId();
        if (!$user) {
            throw new RuntimeException($this->translator->trans('epilog.error.no_user_assigned', [], 'epilog'));
        }

        // SVG generieren
        $svgContent = $this->documentGenerationService->generateJigSvg(
            $grid,
            $product,
            0, // offsetX
            0, // offsetY
            $jigColor,
            $numberingColor,
            $fontSize
        );

        // JSON-Konfiguration erstellen für Jig
        $jsonConfig = $this->buildEpilogConfigForJig($grid, $laser, $user, $svgContent, $jigColor, $numberingColor);

        // An Epilog Runner Service senden
        $prnContent = $this->sendToEpilogRunner($svgContent, $jsonConfig, $laser);

        // Dateiname generieren
        $filename = sprintf(
            'jig_%s_%s_%s.prn',
            $grid->getName(),
            $jigColor,
            $numberingColor
        );

        return [
            'content' => $prnContent,
            'filename' => $filename,
            'contentType' => 'application/octet-stream'
        ];
    }

    /**
     * Erstellt die JSON-Konfiguration für Epilog
     */
    private function buildEpilogConfig(Task $task, Laser $laser, User $user, string $svgContent, int $side = 1): array
    {
        $builder = $this->configFactory->createBuilder($laser);
        return $builder->buildConfig($task, $laser, $user, $svgContent, $side);
    }

    /**
     * Erstellt die JSON-Konfiguration für Jig
     */
    private function buildEpilogConfigForJig(
        $grid,
        Laser $laser,
        User $user,
        string $svgContent,
        string $jigColor,
        string $numberingColor
    ): array {
        $builder = $this->configFactory->createBuilder($laser);
        return $builder->buildConfigForJig($grid, $laser, $user, $svgContent, $jigColor, $numberingColor);
    }

    /**
     * Sendet SVG und JSON an den Epilog Runner Service
     */
    private function sendToEpilogRunner(string $svgContent, array $jsonConfig, Laser $laser): string
    {
        // Bestimme Machine Type basierend auf Laser Model
        $machineType = $laser->getModel();

        // Bereite die POST-Daten vor
        $boundary = uniqid();
        $delimiter = '-------------' . $boundary;

        $postData = $this->buildMultipartFormData([
            'svg' => [
                'content' => $svgContent,
                'filename' => 'task.svg',
                'type' => 'image/svg+xml'
            ],
            'settings' => [
                'content' => json_encode($jsonConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'filename' => 'settings.json',
                'type' => 'application/json'
            ],
            'machineType' => $machineType,
            'outputFormat' => 'binary'
        ], $delimiter);

        // HTTP-Kontext erstellen
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => [
                    'Content-Type: multipart/form-data; boundary=' . $delimiter,
                    'Content-Length: ' . strlen($postData)
                ],
                'content' => $postData,
                'timeout' => 30,
                'ignore_errors' => true
            ]
        ]);

        // Request senden
        $url = $this->epilogServerUrl . '/convert';
        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            $error = error_get_last();
            $errorMessage = $error['message'] ?? $this->translator->trans('epilog.error.unknown_error', [], 'epilog');
            throw new RuntimeException(
                $this->translator->trans('epilog.error.service_unreachable', ['%error%' => $errorMessage], 'epilog')
            );
        }

        // Prüfe HTTP Status
        $status = $this->getHttpStatusFromHeaders($http_response_header ?? []);
        if ($status !== 200) {
            throw new RuntimeException($this->translator->trans('epilog.error.service_error', [
                '%status%' => $status,
                '%response%' => substr($response, 0, 500)
            ], 'epilog'));
        }

        // Prüfe ob Response leer ist
        if (empty($response)) {
            throw new RuntimeException($this->translator->trans('epilog.error.empty_response', [], 'epilog'));
        }

        return $response;
    }

    /**
     * Erstellt Multipart Form Data
     */
    private function buildMultipartFormData(array $data, string $delimiter): string
    {
        $result = '';

        foreach ($data as $name => $value) {
            $result .= "--" . $delimiter . "\r\n";

            if (is_array($value) && isset($value['content'])) {
                // File upload
                $result .= 'Content-Disposition: form-data; name="' . $name . '"';
                if (isset($value['filename'])) {
                    $result .= '; filename="' . $value['filename'] . '"';
                }
                $result .= "\r\n";
                if (isset($value['type'])) {
                    $result .= 'Content-Type: ' . $value['type'] . "\r\n";
                }
                $result .= "\r\n";
                $result .= $value['content'] . "\r\n";
            } else {
                // Regular field
                $result .= 'Content-Disposition: form-data; name="' . $name . '"' . "\r\n";
                $result .= "\r\n";
                $result .= $value . "\r\n";
            }
        }

        $result .= "--" . $delimiter . "--\r\n";

        return $result;
    }

    /**
     * Extrahiert HTTP Status Code aus Response Headers
     */
    private function getHttpStatusFromHeaders(array $headers): int
    {
        if (empty($headers)) {
            return 0;
        }

        // Erste Zeile enthält Status
        if (preg_match('/HTTP\/\S+\s+(\d{3})/', $headers[0], $matches)) {
            return (int)$matches[1];
        }

        return 0;
    }

    /**
     * Prüft ob ein Laser ein Epilog Laser ist
     */
    public static function isEpilogLaser(?Laser $laser): bool
    {
        if (!$laser) {
            return false;
        }

        $manufacturer = strtolower($laser->getManufacturer() ?? '');
        return $manufacturer === 'epilog';
    }
}
