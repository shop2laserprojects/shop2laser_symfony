<?php

namespace App\Service;

use App\Config\OrderStatuses;
use App\Config\TaskStatuses;
use App\Entity\FileTransferCredential;
use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class WebDavExportService
{
    private EntityManagerInterface $entityManager;
    private ParameterBagInterface $parameterBag;
    private DocumentGenerationService $documentGenerationService;
    private FileTransferService $fileTransferService;
    private string $webdavBasePath = '';

    private LoggerInterface $logger;
    private TranslatorInterface $translator;

    public function __construct(
        EntityManagerInterface $entityManager,
        ParameterBagInterface $parameterBag,
        DocumentGenerationService $documentGenerationService,
        FileTransferService $fileTransferService,
        LoggerInterface $fileTransferLogger,
        TranslatorInterface $translator
    ) {
        $this->entityManager = $entityManager;
        $this->parameterBag = $parameterBag;
        $this->documentGenerationService = $documentGenerationService;
        $this->fileTransferService = $fileTransferService;
        $this->logger = $fileTransferLogger;
        $this->translator = $translator;
    }


    /**
     * Exportiert SVG und PDF für einen Task und lädt sie per WebDAV hoch
     */
    public function exportTaskFiles(Task $task, ?FileTransferCredential $credential = null): bool
    {
        if (!$credential) {
            throw new InvalidArgumentException('Keine WebDAV-Zugangsdaten angegeben');
        }

        if (strtolower($credential->getType()) !== 'webdav') {
            throw new InvalidArgumentException('Ungültiger Credential-Typ: ' . $credential->getType() . '. Erwartet: webdav');
        }

        $this->webdavBasePath = $credential->getBasePath();

        try {
            // FileTransferService mit den Credentials konfigurieren
            $this->fileTransferService->setCredential($credential);

            // Alle SVGs für den Task generieren (eine pro Seite)
            $svgContents = $this->documentGenerationService->generateAllTaskSvgs($task);

            $task->setStatus(TaskStatuses::Processed);
            $this->entityManager->flush();

            // Laufzettel generieren
            $pdfContent = $this->documentGenerationService->generateDocketPdf($task);
            $this->updateOrderStatuses($task);

            // Dateinamen erstellen
            $dateStr = $task->getCtime()->format('Y-m-d');
            $taskNumber = $task->getTaskNumber() ?: $task->getUuid();

            $grid = $task->getGridId();
            $gridName = $grid
                ? $this->sanitizeFilenameSegment($grid->getName())
                : $this->translator->trans('task.file.laser_job', [], 'task');

            // Laser-Ordner direkt vom Task bestimmen (nicht aus Dateinamen parsen)
            $laser = $grid ? $grid->getLaserId() : null;
            $laserFolder = $laser
                ? ($laser->getExportFolder() ?: preg_replace('/[^a-zA-Z0-9_-]/', '_', $laser->getName()))
                : 'default';

            $files = [];

            // Für jede Seite eine SVG-Datei erstellen
            foreach ($svgContents as $side => $svgContent) {
                $svgFilename = sprintf('%s - %s - %s - %s %d.svg',
                    $dateStr,
                    $gridName,
                    $taskNumber,
                    $this->translator->trans('task.file.page', [], 'task'),
                    $side
                );
                $files[$svgFilename] = $svgContent;
            }

            // Laufzettel hinzufügen
            $pdfFilename = sprintf('%s - %s - %s.pdf',
                $dateStr,
                $this->translator->trans('task.file.docket', [], 'task'),
                $taskNumber
            );
            $files[$pdfFilename] = $pdfContent;

            // Vorschaubilder (JPG aus Amazon ZIP) hinzufügen
            $projectDir = $this->parameterBag->get('kernel.project_dir');
            $positionIndex = 0;
            foreach ($task->getOrderPositions() as $orderPosition) {
                $positionIndex++;
                $elements = $orderPosition->getElements() ?? [];
                foreach ($elements as $element) {
                    if (($element['type'] ?? '') === 'amazon_svg' && !empty($element['preview_image_path'])) {
                        $imagePath = $projectDir . '/var/uploads/' . $element['preview_image_path'];
                        if (file_exists($imagePath)) {
                            $order = $orderPosition->getOrderId();
                            $orderNumber = $order ? $order->getOrderId() : $orderPosition->getUuid();
                            $ext = pathinfo($element['preview_image_path'], PATHINFO_EXTENSION) ?: 'jpg';
                            $imageFilename = sprintf(
                                '%s - %s - %s - Vorschau %s - %d.%s',
                                $dateStr,
                                $gridName,
                                $taskNumber,
                                $orderNumber,
                                $positionIndex,
                                $ext
                            );
                            $files[$imageFilename] = file_get_contents($imagePath);
                        }
                        break; // Nur das erste amazon_svg-Element pro Position
                    }
                }
            }

            // Dateien hochladen
            return $this->uploadFiles($dateStr, $files, $laserFolder);
        } catch (Exception $e) {
            $this->logger->error('WebDAV Export Exception: ' . $e->getMessage(), ['exception' => $e]);
            return false;
        }
    }

    /**
     * Prüft, ob die WebDAV-Verbindung mit den angegebenen Credentials funktioniert
     */
    public function testConnection(?FileTransferCredential $credential = null): bool
    {
        if (!$credential) {
            return false;
        }

        if (strtolower($credential->getType()) !== 'webdav') {
            $this->logger->error('Ungültiger Credential-Typ: ' . $credential->getType() . '. Erwartet: webdav');
            return false;
        }

        return $this->fileTransferService->testConnection($credential);
    }

    /**
     * Lädt Dateien hoch
     *
     * @param string $dateFolder Datum-Ordner (YYYY-MM-DD)
     * @param array $files Dateiname → Inhalt
     * @param string $laserFolder Ziel-Laser-Ordner (bereits bestimmt)
     */
    private function uploadFiles(string $dateFolder, array $files, string $laserFolder = 'default'): bool
    {
        try {
            // Basis-Verzeichnis
            $baseDir = rtrim($this->webdavBasePath, '/');
            if (!empty($baseDir)) {
                $baseDir .= '/';
            }

            // Laser-Verzeichnis erstellen
            $laserDir = $baseDir . $laserFolder;
            $this->logger->info('Laser directory: ' . $laserDir);
            $this->fileTransferService->createDirectory($laserDir);

            // Datum-Unterverzeichnis erstellen
            $dateDir = $laserDir . '/' . $dateFolder;
            $this->logger->info('Date directory: ' . $dateDir);
            $this->fileTransferService->createDirectory($dateDir);

            // Dateien hochladen
            return $this->fileTransferService->uploadFiles($dateDir, $files);
        } catch (Exception $e) {
            $this->logger->error('WebDAV Upload General Exception: ' . $e->getMessage());
            return false;
        }
    }

    private function sanitizeFilenameSegment(string $name): string
    {
        // Ersetze Zeichen, die auf Windows/FTPS/WebDAV-Servern in Dateinamen ungültig sind
        return trim(preg_replace('/[\/\\\\:*?"<>|]+/', '-', $name), ' -');
    }

    /**
     * Aktualisiert die Status der Bestellungen
     */
    private function updateOrderStatuses(Task $task): void
    {
        $processedOrders = [];

        foreach ($task->getOrderPositions() as $orderPosition) {
            $order = $orderPosition->getOrderId();
            if ($order && !in_array($order->getUuid(), $processedOrders)) {
                $orderPositions = $order->getOrderPositions();
                $totalPositions = $orderPositions->count();
                $positionsWithTask = $orderPositions->filter(function ($position) {
                    return $position->getTaskId() !== null;
                })->count();

                if ($positionsWithTask === 0) {
                    $order->setStatus(OrderStatuses::ToProcess);
                } elseif ($positionsWithTask < $totalPositions) {
                    $order->setStatus(OrderStatuses::PartiallyProcessed);
                } else {
                    $order->setStatus(OrderStatuses::Processed);
                }

                $this->entityManager->persist($order);
                $processedOrders[] = $order->getUuid();
            }
        }

        $this->entityManager->flush();
    }
}
