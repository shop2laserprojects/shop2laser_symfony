<?php

namespace App\Command;

use App\Config\ApiServices;
use App\Entity\ProductImportJob;
use App\Message\ProcessProductImportMessage;
use App\Repository\UserRepository;
use App\Service\ProductImportService;
use App\Service\UuidService;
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
    name: 'app:import:amazon:products',
    description: 'Schedule Amazon product import jobs',
)]
class ImportAmazonProductsCommand extends Command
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
            ->addOption('user-uuid', null, InputOption::VALUE_REQUIRED, 'UUID of the user to import products for')
            ->addOption('all-users', null, InputOption::VALUE_NONE, 'Schedule import for all users with Amazon credentials')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force import even if one is already running')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be scheduled without actually doing it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $userUuid = $input->getOption('user-uuid');
        $allUsers = $input->getOption('all-users');
        $force = $input->getOption('force');
        $dryRun = $input->getOption('dry-run');

        if (!$userUuid && !$allUsers) {
            $io->error('Please provide either --user-uuid or --all-users option');
            return Command::FAILURE;
        }

        $io->title('Amazon Product Import Scheduler');

        // Get users to process
        if ($allUsers) {
            $users = $this->userRepository->findUsersWithApiCredentials();
        } else {
            $user = $this->userRepository->findOneBy(['uuid' => $userUuid]);
            if (!$user) {
                $io->error('User with UUID ' . $userUuid . ' not found');
                return Command::FAILURE;
            }
            $users = [$user];
        }

        $scheduledCount = 0;
        $skippedCount = 0;

        foreach ($users as $user) {
            $io->section("Processing user: {$user->getEmailAddress()}");

            // Check if user has Amazon credentials and access
            $availableChannels = $this->productImportService->getAvailableChannelsForUser($user);
            if (!isset($availableChannels[ApiServices::AMAZON])) {
                $io->text('No Amazon credentials or access - skipping');
                $skippedCount++;
                continue;
            }

            // Check if user already has a running import
            if (!$force && $this->productImportService->hasRunningImportForUser($user)) {
                $io->text('Import already running - skipping');
                $skippedCount++;
                continue;
            }

            if ($dryRun) {
                $io->text("Would schedule Amazon import");
                $scheduledCount++;
                continue;
            }

            // Schedule the Amazon import
            try {
                $job = new ProductImportJob();
                $job->setUuid($this->uuidService->generateUuid());
                $job->setUser($user);
                $job->setChannels([ApiServices::AMAZON]);
                $job->setStatus(ProductImportJob::STATUS_PENDING);

                $this->entityManager->persist($job);
                $this->entityManager->flush();

                // Dispatch to queue
                $this->messageBus->dispatch(new ProcessProductImportMessage($job->getUuid()));

                $io->success("Scheduled Amazon import");
                $scheduledCount++;

            } catch (Exception $e) {
                $io->error("Failed to schedule import: " . $e->getMessage());
            }
        }

        $io->success("Processed {$scheduledCount} Amazon imports, skipped {$skippedCount} users");

        return Command::SUCCESS;
    }
}
