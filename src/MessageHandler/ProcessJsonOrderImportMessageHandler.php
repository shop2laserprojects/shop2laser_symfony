<?php

namespace App\MessageHandler;

use App\Entity\OrderImportJob;
use App\Entity\User;
use App\Message\ProcessJsonOrderImportMessage;
use App\Repository\OrderImportJobRepository;
use App\Repository\UserRepository;
use App\Service\OrderImportService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use DateTime;

#[AsMessageHandler]
class ProcessJsonOrderImportMessageHandler
{
    public function __construct(
        private OrderImportService $orderImportService,
        private UserRepository $userRepository,
        private OrderImportJobRepository $jobRepository,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger
    ) {
    }

    public function __invoke(ProcessJsonOrderImportMessage $message): void
    {
        $this->logger->info('Processing JSON order import message', [
            'user_id' => $message->getUserId(),
            'source' => $message->getSource(),
            'job_uuid' => $message->getJobId(),
            'order_count' => count($message->getOrderData()['orders'] ?? [])
        ]);

        $job = null;

        try {
            // Get user
            $user = $this->userRepository->find($message->getUserId());
            if (!$user) {
                throw new \RuntimeException('User not found: ' . $message->getUserId());
            }

            // Get job if provided
            if ($message->getJobId()) {
                $job = $this->jobRepository->find($message->getJobId());
                if ($job) {
                    $job->setStatus(OrderImportJob::STATUS_RUNNING);
                    $job->setStartedAt(new DateTime());
                    $this->entityManager->flush();
                }
            }

            // Process the import - pass the existing job to avoid creating a duplicate
            $options = $message->getOptions();
            if ($job) {
                $options['existing_job'] = $job;
            }

            $result = $this->orderImportService->importFromJson(
                $message->getOrderData(),
                $user,
                $message->getSource(),
                $options
            );

            $this->logger->info('JSON order import message processed', [
                'user_id' => $message->getUserId(),
                'job_uuid' => $message->getJobId(),
                'imported' => $result->getImportedCount(),
                'updated' => $result->getUpdatedCount(),
                'errors' => $result->getErrorCount()
            ]);
        } catch (\Exception $e) {
            // Update job status if available
            if ($job) {
                $job->setStatus(OrderImportJob::STATUS_FAILED);
                $job->setCompletedAt(new DateTime());
                $job->setErrorMessage($e->getMessage());
                $this->entityManager->flush();
            }

            $this->logger->error('Failed to process JSON order import message', [
                'user_id' => $message->getUserId(),
                'job_uuid' => $message->getJobId(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            throw $e;
        }
    }
}
