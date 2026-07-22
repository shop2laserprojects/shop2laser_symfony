<?php

namespace App\Command;

use App\Config\FileTransferTypes;
use App\Config\TaskStatuses;
use App\Entity\FileTransferCredential;
use App\Entity\Task;
use App\Repository\FileTransferCredentialRepository;
use App\Repository\TaskRepository;
use App\Service\FtpsExportService;
use App\Service\WebDavExportService;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(
    name: 'app:upload-tasks',
    description: 'Lädt alle Tasks mit Status "toProcess" hoch und setzt sie auf "transferred"',
)]
#[Autowire(service: 'monolog.logger.task_upload', lazy: true)]
class UploadTasksCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private TaskRepository $taskRepository;
    private FileTransferCredentialRepository $fileTransferCredentialRepository;
    private FtpsExportService $ftpsExportService;
    private WebDavExportService $webDavExportService;
    private LoggerInterface $logger;
    private TranslatorInterface $translator;

    public function __construct(
        EntityManagerInterface $entityManager,
        TaskRepository $taskRepository,
        FileTransferCredentialRepository $fileTransferCredentialRepository,
        FtpsExportService $ftpsExportService,
        WebDavExportService $webDavExportService,
        LoggerInterface $logger,
        TranslatorInterface $translator
    ) {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->taskRepository = $taskRepository;
        $this->fileTransferCredentialRepository = $fileTransferCredentialRepository;
        $this->ftpsExportService = $ftpsExportService;
        $this->webDavExportService = $webDavExportService;
        $this->logger = $logger;
        $this->translator = $translator;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger->warning('=== AUTOMATISCHER TASK-UPLOAD ===');
        $output->writeln('=== AUTOMATISCHER TASK-UPLOAD ===');

        // Optimierung: Erst User mit aktiven Credentials holen, dann nur DEREN Tasks laden
        // (statt alle Tasks aller User zu laden und danach zu filtern)
        $output->writeln('--- Lade User mit aktiven Credentials... ---');
        $activeCredentials = $this->fileTransferCredentialRepository->findBy(['isActive' => true]);

        if (empty($activeCredentials)) {
            $output->writeln('[OK] Keine aktiven Credentials gefunden.');
            $this->logger->warning('[OK] Keine aktiven Credentials gefunden.');
            return Command::SUCCESS;
        }

        // Gruppiere Credentials nach User
        $credentialsByUser = [];
        foreach ($activeCredentials as $credential) {
            $userId = $credential->getUser()->getUuid();
            if (!isset($credentialsByUser[$userId])) {
                $credentialsByUser[$userId] = [
                    'user' => $credential->getUser(),
                    'credentials' => [],
                ];
            }
            $credentialsByUser[$userId]['credentials'][] = $credential;
        }

        $output->writeln(sprintf('Gefunden: %d User mit aktiven Credentials', count($credentialsByUser)));

        $totalProcessedTasks = 0;
        $totalFailedTasks = 0;

        // Verarbeite jeden User MIT Credentials
        foreach ($credentialsByUser as $userId => $userData) {
            $user = $userData['user'];
            $credentials = $userData['credentials'];

            // Setze die Locale des Benutzers für die Übersetzungen
            $userLocale = $user->getLocale() ?: 'de';
            if ($this->translator instanceof LocaleAwareInterface) {
                $this->translator->setLocale($userLocale);
            }

            // Lade Tasks NUR für diesen User (nicht alle 200 auf einmal!)
            $userTasks = $this->taskRepository->findBy([
                'status' => TaskStatuses::ToProcess,
                'user_id' => $user,
            ]);

            if (empty($userTasks)) {
                $output->writeln(sprintf('  [SKIP] Keine Tasks für %s', $user->getEmailAddress()));
                continue;
            }

            $output->writeln(
                sprintf(
                    '--- Verarbeite %d Tasks für Benutzer: %s ---',
                    count($userTasks),
                    $user->getEmailAddress()
                )
            );
            $this->logger->warning(
                sprintf(
                    '--- Verarbeite %d Tasks für Benutzer: %s ---',
                    count($userTasks),
                    $user->getEmailAddress()
                )
            );

            // Teste alle Verbindungen vor dem Upload
            $workingCredentials = $this->testAllConnections($credentials, $output);

            if (count($workingCredentials) === 0) {
                $output->writeln(
                    sprintf(
                        '  [WARN] Keine funktionierenden Verbindungen für %s. Tasks werden übersprungen.',
                        $user->getEmailAddress()
                    )
                );
                $this->logger->warning(
                    sprintf(
                        'Keine funktionierenden FTPS/WebDAV-Verbindungen für Benutzer %s gefunden.',
                        $user->getEmailAddress()
                    )
                );
                continue;
            }

            $output->writeln(
                sprintf(
                    '  %d von %d Verbindungen funktionieren',
                    count($workingCredentials),
                    count($credentials)
                )
            );

            // Verarbeite jeden Task für diesen Benutzer
            foreach ($userTasks as $task) {
                $taskProcessed = false;

                $output->writeln(sprintf('  Verarbeite Task #%s...', $task->getUuid()));
                $this->logger->warning(sprintf('Verarbeite Task #%s...', $task->getUuid()));

                // Versuche Upload mit jedem funktionierenden Credential
                foreach ($workingCredentials as $credential) {
                    $output->writeln(sprintf('    → Versuche %s-Upload...', $credential->getType()));

                    try {
                        $result = $this->uploadTaskWithCredential($task, $credential);

                        if ($result) {
                            $output->writeln(
                                sprintf(
                                    '    ✓ Task #%s erfolgreich mit %s hochgeladen',
                                    $task->getUuid(),
                                    $credential->getType()
                                )
                            );
                            $this->logger->warning(
                                sprintf(
                                    'Task #%s erfolgreich mit %s hochgeladen',
                                    $task->getUuid(),
                                    $credential->getType()
                                )
                            );

                            // Sofort speichern – verhindert "MySQL server has gone away"
                            // da Uploads lange dauern können
                            $task->setStatus(TaskStatuses::Transferred);
                            $this->entityManager->persist($task);
                            $this->entityManager->flush();

                            $taskProcessed = true;
                            $totalProcessedTasks++;
                            break;
                        } else {
                            $output->writeln(
                                sprintf(
                                    '    ✗ Upload von Task #%s mit %s fehlgeschlagen',
                                    $task->getUuid(),
                                    $credential->getType()
                                )
                            );
                            $this->logger->warning(
                                sprintf(
                                    'Upload von Task #%s mit %s fehlgeschlagen',
                                    $task->getUuid(),
                                    $credential->getType()
                                )
                            );
                        }
                    } catch (Exception $e) {
                        $output->writeln(
                            sprintf(
                                '    ✗ Exception: %s',
                                $e->getMessage()
                            )
                        );
                        $this->logger->warning(
                            sprintf(
                                'Fehler beim Upload von Task #%s mit %s: %s',
                                $task->getUuid(),
                                $credential->getType(),
                                $e->getMessage()
                            )
                        );
                    }
                }

                if (!$taskProcessed) {
                    $output->writeln(
                        sprintf(
                            '  [ERROR] Task #%s konnte mit keinem Credential hochgeladen werden',
                            $task->getUuid()
                        )
                    );
                    $this->logger->warning(
                        sprintf(
                            'Task #%s konnte mit keinem Credential hochgeladen werden',
                            $task->getUuid()
                        )
                    );
                    $totalFailedTasks++;
                }
            }

            $processedCount = count(
                array_filter(
                    $userTasks,
                    fn($task) => $task->getStatus() === TaskStatuses::Transferred
                )
            );
            $output->writeln(
                sprintf(
                    '[OK] %d von %d Tasks für Benutzer %s verarbeitet',
                    $processedCount,
                    count($userTasks),
                    $user->getEmailAddress()
                )
            );
            $this->logger->warning(
                sprintf(
                    '[OK] %d von %d Tasks für Benutzer %s verarbeitet',
                    $processedCount,
                    count($userTasks),
                    $user->getEmailAddress()
                )
            );
        }

        $summary = sprintf(
            '[FERTIG] %d Tasks erfolgreich verarbeitet, %d fehlgeschlagen',
            $totalProcessedTasks,
            $totalFailedTasks
        );
        $output->writeln($summary);
        $this->logger->warning($summary);

        return $totalFailedTasks > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Testet alle Verbindungen und gibt nur die funktionierenden zurück
     *
     * @param FileTransferCredential[] $credentials
     * @return FileTransferCredential[]
     */
    private function testAllConnections(array $credentials, OutputInterface $output): array
    {
        $workingCredentials = [];

        foreach ($credentials as $credential) {
            $output->writeln(sprintf('  Teste %s-Verbindung...', $credential->getType()));

            try {
                $connectionWorks = false;

                if (strtolower($credential->getType()) === strtolower(FileTransferTypes::FTPS)) {
                    $connectionWorks = $this->ftpsExportService->testConnection($credential);
                } elseif (strtolower($credential->getType()) === strtolower(FileTransferTypes::WEBDAV)) {
                    $connectionWorks = $this->webDavExportService->testConnection($credential);
                } else {
                    $output->writeln(sprintf('  [WARN] Unbekannter Typ: %s', $credential->getType()));
                    continue;
                }

                if ($connectionWorks) {
                    $output->writeln(sprintf('  ✓ %s-Verbindung OK', $credential->getType()));
                    $workingCredentials[] = $credential;
                } else {
                    $output->writeln(sprintf('  ✗ %s-Verbindung fehlgeschlagen', $credential->getType()));
                    $this->logger->warning(sprintf('%s-Verbindung fehlgeschlagen', $credential->getType()));
                }
            } catch (Exception $e) {
                $output->writeln(sprintf('  ✗ Exception beim Verbindungstest: %s', $e->getMessage()));
                $this->logger->warning(
                    sprintf(
                        'Fehler beim Testen der %s-Verbindung: %s',
                        $credential->getType(),
                        $e->getMessage()
                    )
                );
            }
        }

        return $workingCredentials;
    }

    /**
     * Lädt einen Task mit den gegebenen Credentials hoch
     */
    private function uploadTaskWithCredential(Task $task, FileTransferCredential $credential): bool
    {
        try {
            if (strtolower($credential->getType()) === strtolower(FileTransferTypes::FTPS)) {
                return $this->ftpsExportService->exportTaskFiles($task, $credential);
            } elseif (strtolower($credential->getType()) === strtolower(FileTransferTypes::WEBDAV)) {
                return $this->webDavExportService->exportTaskFiles($task, $credential);
            } else {
                $this->logger->warning(sprintf('Unbekannter Credential-Typ: %s', $credential->getType()));
                return false;
            }
        } catch (Exception $e) {
            $this->logger->warning(sprintf('Fehler beim Upload: %s', $e->getMessage()));
            return false;
        }
    }
}