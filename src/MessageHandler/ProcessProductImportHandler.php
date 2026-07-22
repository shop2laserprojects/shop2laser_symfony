<?php

namespace App\MessageHandler;

use App\Entity\ProductImportJob;
use App\Message\ProcessProductImportMessage;
use App\Repository\ProductImportJobRepository;
use App\Service\ProductImportService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class ProcessProductImportHandler
{
    public function __construct(
        private ProductImportJobRepository $jobRepository,
        private EntityManagerInterface $entityManager,
        private ProductImportService $productImportService,
        private LoggerInterface $logger,
        private LoggerInterface $productImportLogger
    ) {
    }

    public function __invoke(ProcessProductImportMessage $message): void
    {
        $jobId = $message->getJobId();
        $this->productImportLogger->info('Message Handler: Product Import Job empfangen', [
            'jobId' => $jobId,
            'messageId' => spl_object_hash($message)
        ]);

        $job = $this->jobRepository->find($jobId);
        if (!$job) {
            $this->productImportLogger->error('Product Import Job nicht gefunden', ['jobId' => $jobId]);
            return;
        }

        if (!$job->isPending()) {
            $this->productImportLogger->info('Product Import Job bereits verarbeitet oder in Bearbeitung - Handler übersprungen', [
                'jobId' => $jobId,
                'status' => $job->getStatus(),
                'userId' => $job->getUser()->getUuid(),
                'reason' => 'Job ist nicht mehr im PENDING Status (möglicherweise bereits von anderem Handler verarbeitet)'
            ]);
            return;
        }

        try {
            // Mark job as running
            $job->setStatus(ProductImportJob::STATUS_RUNNING);
            $job->setStartedAt(new DateTime());
            $this->entityManager->flush();

            $this->productImportLogger->info('Product Import Job Status auf RUNNING gesetzt', [
                'jobId' => $jobId,
                'channels' => $job->getChannels(),
                'userId' => $job->getUser()->getUuid(),
                'userEmail' => $job->getUser()->getEmailAddress(),
                'startedAt' => $job->getStartedAt()->format('Y-m-d H:i:s')
            ]);

            // Process the import with timeout protection
            $this->productImportLogger->info('Starte Product Import Service...', ['jobId' => $jobId]);
            
            try {
                $result = $this->productImportService->processImport($job);
                $this->productImportLogger->info('Product Import Service abgeschlossen', [
                    'jobId' => $jobId,
                    'result' => $result
                ]);
            } catch (Exception $importException) {
                $this->productImportLogger->error('Product Import Service Fehler', [
                    'jobId' => $jobId,
                    'error' => $importException->getMessage(),
                    'file' => $importException->getFile(),
                    'line' => $importException->getLine(),
                    'trace' => $importException->getTraceAsString()
                ]);
                throw $importException; // Re-throw to be caught by outer catch
            }

            // Update job with results
            $job->setStatus(ProductImportJob::STATUS_COMPLETED);
            $job->setCompletedAt(new DateTime());
            $job->setTotalImported($result['totalImported']);
            $job->setImportDetails($result['details']);

            $this->productImportLogger->info('Product Import Job erfolgreich abgeschlossen', [
                'jobId' => $jobId,
                'totalImported' => $result['totalImported'],
                'completedAt' => $job->getCompletedAt()->format('Y-m-d H:i:s'),
                'duration' => $job->getCompletedAt()->getTimestamp() - $job->getStartedAt()->getTimestamp() . ' Sekunden',
                'channelDetails' => $result['details']
            ]);

        } catch (Exception $e) {
            $this->productImportLogger->error('Product Import Job fehlgeschlagen', [
                'jobId' => $jobId,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            // Ensure job is marked as failed even if there's an error
            try {
                $job->setStatus(ProductImportJob::STATUS_FAILED);
                $job->setCompletedAt(new DateTime());
                $job->setErrorMessage($e->getMessage());
            } catch (Exception $dbException) {
                $this->productImportLogger->error('Fehler beim Setzen des Job Status auf FAILED', [
                    'jobId' => $jobId,
                    'originalError' => $e->getMessage(),
                    'dbError' => $dbException->getMessage()
                ]);
            }
        }

        $this->entityManager->flush();
        
        $this->productImportLogger->info('Message Handler: Product Import Job Verarbeitung abgeschlossen', [
            'jobId' => $jobId,
            'finalStatus' => $job->getStatus()
        ]);
    }
}
