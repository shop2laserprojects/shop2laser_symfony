<?php

namespace App\Command;

use App\Message\ProcessFileTransferOrderImportMessage;
use App\Repository\OrderImportCredentialRepository;
use App\Service\FileTransferImportService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand(
    name: 'app:file-transfer-order-import:retry-failed',
    description: 'Retry failed File Transfer Order Imports from /failed folder'
)]
class RetryFailedFileTransferImportsCommand extends Command
{
    public function __construct(
        private OrderImportCredentialRepository $credentialRepository,
        private FileTransferImportService $fileTransferImportService,
        private MessageBusInterface $messageBus
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('File Transfer Order Import - Retry Failed');

        // Alle aktiven File Transfer Credentials
        $credentials = $this->credentialRepository->findBy([
            'type' => ['ftps', 'webdav'],
            'isActive' => true,
        ]);

        if (empty($credentials)) {
            $io->warning('Keine aktiven File Transfer Credentials gefunden.');
            return Command::SUCCESS;
        }

        $io->writeln(sprintf('Gefunden: %d aktive Credentials', count($credentials)));
        $io->newLine();

        $totalRetried = 0;

        foreach ($credentials as $credential) {
            $io->section(sprintf('Processing: %s (%s)', $credential->getName(), $credential->getUuid()));

            try {
                $retriedCount = $this->retryFailedFiles($credential, $io);
                $totalRetried += $retriedCount;

                if ($retriedCount > 0) {
                    $io->success(sprintf('%d Dateien zum erneuten Import dispatched', $retriedCount));
                } else {
                    $io->writeln('  → Keine Dateien im Failed-Ordner');
                }
            } catch (\Exception $e) {
                $io->error(sprintf('Fehler bei Credential %s: %s', $credential->getName(), $e->getMessage()));
                continue;
            }
        }

        $io->newLine();
        $io->success(sprintf('Insgesamt %d Failed-Import-Jobs erneut dispatched', $totalRetried));

        return Command::SUCCESS;
    }

    /**
     * Verarbeitet Failed-Dateien für ein Credential
     */
    private function retryFailedFiles($credential, SymfonyStyle $io): int
    {
        $filesystem = $this->fileTransferImportService->createFilesystem($credential);
        $failedPath = rtrim($credential->getFailedPath(), '/');

        // Liste alle ZIP-Dateien im Failed-Ordner
        $failedFiles = [];

        try {
            $listing = $filesystem->listContents($failedPath, false); // nicht rekursiv

            foreach ($listing as $item) {
                if ($item->isFile() && str_ends_with(strtolower($item->path()), '.zip')) {
                    // Nur Dateiname ohne Pfad
                    $fileName = basename($item->path());
                    $failedFiles[] = $fileName;
                }
            }
        } catch (\Exception $e) {
            $io->warning(sprintf('Fehler beim Auflisten des Failed-Ordners: %s', $e->getMessage()));
            return 0;
        }

        if (empty($failedFiles)) {
            return 0;
        }

        $io->writeln(sprintf('  → Gefunden: %d Dateien im Failed-Ordner', count($failedFiles)));

        $dispatched = 0;

        foreach ($failedFiles as $fileName) {
            // Verschiebe Datei zurück in einen "retry" Ordner im Import-Pfad
            // Damit wird sie vom regulären Scheduler nicht mehr gefunden, 
            // aber wir können sie direkt verarbeiten

            $failedFilePath = $failedPath . '/' . $fileName;
            $retryPath = rtrim($credential->getImportPath(), '/') . '/retry/' . $fileName;

            try {
                // Erstelle retry-Ordner falls nicht vorhanden
                try {
                    $filesystem->createDirectory(dirname($retryPath));
                } catch (\Exception $e) {
                    // Ordner existiert bereits - ignorieren
                }

                // Verschiebe Datei
                $filesystem->move($failedFilePath, $retryPath);

                // Dispatch Import Job
                $message = new ProcessFileTransferOrderImportMessage(
                    $credential->getUuid(),
                    $retryPath
                );

                $this->messageBus->dispatch($message);
                $dispatched++;

                $io->writeln(sprintf('    ✓ Retry dispatched: %s', $fileName));
            } catch (\Exception $e) {
                $io->error(sprintf('    ✗ Fehler bei %s: %s', $fileName, $e->getMessage()));
                continue;
            }
        }

        return $dispatched;
    }
}