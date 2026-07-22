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
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand(
    name: 'app:import:shopify-products',
    description: 'Schedule Shopify product import jobs',
)]
class ImportShopifyProductsCommand extends Command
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
            ->addArgument('user-uuid', InputArgument::OPTIONAL, 'UUID of the user to import products for')
            ->addOption('all-users', 'a', InputOption::VALUE_NONE, 'Schedule import for all users with Shopify credentials')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force import even if one is already running')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be scheduled without actually doing it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $userUuid = $input->getArgument('user-uuid');
        $allUsers = $input->getOption('all-users');
        $force = $input->getOption('force');
        $dryRun = $input->getOption('dry-run');

        if (!$userUuid && !$allUsers) {
            $io->error('You must provide either a user UUID or use the --all-users option');
            return Command::FAILURE;
        }

        $io->title('Shopify Product Import Scheduler');

        // Get users to process
        if ($allUsers) {
            $users = $this->userRepository->findUsersWithApiCredentials();
        } else {
            $user = $this->userRepository->findOneBy(['uuid' => $userUuid]);
            if (!$user) {
                $io->error(sprintf('User with UUID "%s" not found', $userUuid));
                return Command::FAILURE;
            }
            $users = [$user];
        }

        $scheduledCount = 0;
        $skippedCount = 0;

        foreach ($users as $user) {
            $io->section(sprintf('Processing user %s (%s)', $user->getEmailAddress(), $user->getUuid()));

            // Check if user has Shopify credentials and access
            $availableChannels = $this->productImportService->getAvailableChannelsForUser($user);
            if (!isset($availableChannels[ApiServices::SHOPIFY])) {
                $io->text('No Shopify credentials or access - skipping');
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
                $io->text("Would schedule Shopify import");
                $scheduledCount++;
                continue;
            }

            // Schedule the Shopify import
            try {
                $job = new ProductImportJob();
                $job->setUuid($this->uuidService->generateUuid());
                $job->setUser($user);
                $job->setChannels([ApiServices::SHOPIFY]);
                $job->setStatus(ProductImportJob::STATUS_PENDING);

                $this->entityManager->persist($job);
                $this->entityManager->flush();

                // Dispatch to queue
                $this->messageBus->dispatch(new ProcessProductImportMessage($job->getUuid()));

                $io->success("Scheduled Shopify import");
                $scheduledCount++;

            } catch (Exception $e) {
                $io->error("Failed to schedule import: " . $e->getMessage());
            }
        }

        $io->success(sprintf(
            'Processed %d Shopify imports, skipped %d users',
            $scheduledCount,
            $skippedCount
        ));

        return Command::SUCCESS;
    }
}
