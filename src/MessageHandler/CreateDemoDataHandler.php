<?php

namespace App\MessageHandler;

use App\Entity\User;
use App\Message\CreateDemoDataMessage;
use App\Service\DemoDataService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class CreateDemoDataHandler
{
    private DemoDataService $demoDataService;
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

    public function __construct(
        DemoDataService $demoDataService,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger
    ) {
        $this->demoDataService = $demoDataService;
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    public function __invoke(CreateDemoDataMessage $message): void
    {
        $userId = $message->getUserId();

        $this->logger->info('Processing demo data creation message', [
            'user_id' => $userId
        ]);

        try {
            // Find the user
            $user = $this->entityManager->getRepository(User::class)->find($userId);

            if (!$user) {
                $this->logger->error('User not found for demo data creation', [
                    'user_id' => $userId
                ]);
                return;
            }

            // Only create demo data for demo accounts
            if (!$user->isDemoAccount()) {
                $this->logger->info('User is not a demo account, skipping demo data creation', [
                    'user_id' => $userId
                ]);
                return;
            }

            // Create demo data
            $this->demoDataService->createDemoDataForUser($user);

            $this->logger->info('Demo data creation completed successfully via message handler', [
                'user_id' => $userId
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Failed to create demo data via message handler', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Don't throw the exception to avoid retries for demo data creation
            // Demo data is not critical for the user experience
        }
    }
}
