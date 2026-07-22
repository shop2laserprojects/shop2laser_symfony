<?php

namespace App\MessageHandler;

use App\Message\ProcessFileTransferOrderImportMessage;
use App\Repository\OrderImportCredentialRepository;
use App\Service\FileTransferImportService;
use App\Service\FileTransferOrderImporter;
use App\Service\OrderImportService;
use App\Service\ZipOrderExtractor;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
class ProcessFileTransferOrderImportMessageHandler
{
    public function __construct(
        private OrderImportCredentialRepository $credentialRepository,
        private FileTransferImportService $fileTransferService,
        private ZipOrderExtractor $zipExtractor,
        private FileTransferOrderImporter $orderImporter,
        private OrderImportService $orderImportService,
        private MailerInterface $mailer,
        private LoggerInterface $logger
    ) {
    }

    public function __invoke(ProcessFileTransferOrderImportMessage $message): void
    {
        $credentialUuid = $message->getCredentialUuid();
        $zipFilePath = $message->getZipFilePath();

        $this->logger->info('Processing File Transfer Order Import', [
            'credential' => $credentialUuid,
            'file' => $zipFilePath,
        ]);

        // Credential laden
        $credential = $this->credentialRepository->find($credentialUuid);
        if (!$credential) {
            $this->logger->error('Credential nicht gefunden', ['uuid' => $credentialUuid]);
            return;
        }

        $user = $credential->getUser();

        try {
            // 1. ZIP herunterladen
            $zipContent = $this->fileTransferService->downloadFile($credential, $zipFilePath);

            // 2. ZIP entpacken
            $extracted = $this->zipExtractor->extract($zipContent);

            // 3. JSON konvertieren (Amazon → Unified)
            // SVG-Dateien aus ZIP werden mitübergeben, damit svg_content direkt im Element gespeichert wird
            $svgFiles = [];
            foreach ($extracted['svgs'] ?? [] as $svg) {
                $svgFiles[$svg['filename']] = $svg['content'];
            }
            $result = $this->orderImporter->convertMultiple($extracted['json'], $user, $svgFiles);

            // 4. Orders importieren
            $importedCount = 0;
            $failedCount = 0;

            foreach ($result['success'] as $unifiedJson) {
                try {
                    $this->orderImportService->importFromJson($unifiedJson, $user);
                    $importedCount++;
                } catch (\Exception $e) {
                    $failedCount++;
                    $this->logger->error('Fehler beim Order-Import', [
                        'order_id' => $unifiedJson['order_id'] ?? 'unknown',
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            // 5. Datei verschieben
            if ($failedCount === 0 && empty($result['errors'])) {
                // Alle erfolgreich → processed
                $this->fileTransferService->moveToProcessed($credential, $zipFilePath);

                $this->logger->info('File Transfer Import erfolgreich', [
                    'file' => $zipFilePath,
                    'imported' => $importedCount,
                ]);
            } else {
                // Fehler → failed
                $this->fileTransferService->moveToFailed($credential, $zipFilePath);

                // Email versenden
                $this->sendErrorEmail($credential, $zipFilePath, $result['errors'], $failedCount);

                $this->logger->error('File Transfer Import mit Fehlern', [
                    'file' => $zipFilePath,
                    'imported' => $importedCount,
                    'failed' => $failedCount,
                    'conversion_errors' => count($result['errors']),
                ]);
            }
        } catch (\Exception $e) {
            // Kritischer Fehler → failed + Email
            try {
                $this->fileTransferService->moveToFailed($credential, $zipFilePath);
            } catch (\Exception $moveException) {
                $this->logger->error('Konnte Datei nicht in Failed verschieben', [
                    'file' => $zipFilePath,
                    'error' => $moveException->getMessage(),
                ]);
            }

            $this->sendErrorEmail($credential, $zipFilePath, [$e->getMessage()], 0);

            $this->logger->error('Kritischer Fehler beim File Transfer Import', [
                'file' => $zipFilePath,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function sendErrorEmail(
        $credential,
        string $zipFilePath,
        array $errors,
        int $failedCount
    ): void {
        $notifyEmails = $credential->getNotifyEmails();
        if (empty($notifyEmails)) {
            return;
        }

        $errorList = '';
        foreach ($errors as $orderId => $error) {
            $errorList .= "- Order $orderId: $error\n";
        }

        $body = <<<EMAIL
File Transfer Order Import Fehler

Credential: {$credential->getName()}
ZIP-Datei: $zipFilePath
User: {$credential->getUser()->getEmailAddress()}

Fehler:
$errorList

Fehlgeschlagene Imports: $failedCount

Die Datei wurde in den Failed-Ordner verschoben.
EMAIL;

        try {
            $email = (new Email())
                ->from('noreply@example.com')
                ->to(...$notifyEmails)
                ->subject('File Transfer Order Import Fehler')
                ->text($body);

            $this->mailer->send($email);
        } catch (\Exception $e) {
            $this->logger->error('Konnte Error-Email nicht versenden', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}