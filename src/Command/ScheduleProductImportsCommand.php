<?php

namespace App\Command;

use App\Entity\ProductImportJob;
use App\Message\ProcessProductImportMessage;
use App\Repository\UserRepository;
use App\Service\ProductImportService;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand(
    name: 'app:schedule:product-imports',
    description: 'Schedule automatic product imports for users based on their configuration',
)]
class ScheduleProductImportsCommand extends Command
{
    public function __construct(
        private UserRepository $userRepository,
        private ProductImportService $productImportService,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $messageBus,
        private UuidService $uuidService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force import even if one is already running')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'Schedule import for specific user ID')
            ->addOption('dry-run', null, InputOption::VALUE_NONE,
                'Show what would be scheduled without actually doing it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = $input->getOption('force');
        $userId = $input->getOption('user');
        $dryRun = $input->getOption('dry-run');

        $io->title('Product Import Scheduler');

        // Get users to process
        if ($userId) {
            $user = $this->userRepository->find($userId);
            if (!$user) {
                $io->error("User with ID '$userId' not found");
                return Command::FAILURE;
            }
            $users = [$user];
        } else {
            // Get all users with API credentials
            $users = $this->userRepository->findUsersWithApiCredentials();
        }

        $scheduledCount = 0;
        $skippedCount = 0;

        foreach ($users as $user) {
            $io->section("Processing user: {$user->getEmailAddress()}");

            // Check if user has available channels
            $availableChannels = $this->productImportService->getAvailableChannelsForUser($user);
            if (empty($availableChannels)) {
                $io->text('No available channels - skipping');
                $skippedCount++;
                continue;
            }

            // Check if user already has a running import
            if (!$force && $this->productImportService->hasRunningImportForUser($user)) {
                $io->text('Import already running - skipping');
                $skippedCount++;
                continue;
            }

            // Check if we should schedule an import based on time since last import
            $latestImport = $this->productImportService->getLatestImportForUser($user);
            if (!$force && $latestImport && !$this->shouldScheduleImport($latestImport)) {
                $io->text('Too soon since last import - skipping');
                $skippedCount++;
                continue;
            }

            if ($dryRun) {
                $io->text("Would schedule import for channels: " . implode(', ', array_keys($availableChannels)));
                $scheduledCount++;
                continue;
            }

            // Schedule the import
            try {
                $job = new ProductImportJob();
                $job->setUuid($this->uuidService->generateUuid());
                $job->setUser($user);
                $job->setChannels(array_keys($availableChannels));
                $job->setStatus(ProductImportJob::STATUS_PENDING);

                $this->entityManager->persist($job);
                $this->entityManager->flush();

                // Dispatch to queue
                $this->messageBus->dispatch(new ProcessProductImportMessage($job->getUuid()));

                $io->success("Scheduled import for channels: " . implode(', ', array_keys($availableChannels)));
                $scheduledCount++;

            } catch (Exception $e) {
                $io->error("Failed to schedule import: " . $e->getMessage());
            }
        }

        $io->success("Processed {$scheduledCount} imports, skipped {$skippedCount} users");

        return Command::SUCCESS;
    }

    /**
     * Determine if we should schedule an import based on the last import time
     */
    private function shouldScheduleImport(?ProductImportJob $latestImport): bool
    {
        if (!$latestImport) {
            return true; // No previous import, schedule one
        }

        // Don't schedule if the last import was less than 50 minutes ago
        // (allows for hourly cronjobs without skipping)
        $fiftyMinutesAgo = new DateTime('-50 minutes');

        if ($latestImport->getCreatedAt() > $fiftyMinutesAgo) {
            return false;
        }

        return true;
    }
}
