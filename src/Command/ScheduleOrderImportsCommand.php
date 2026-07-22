<?php

namespace App\Command;

use App\Entity\OrderImportJob;
use App\Message\ProcessOrderImportMessage;
use App\Repository\UserRepository;
use App\Service\UuidService;
use App\Service\ApiAccessService;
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
    name: 'app:schedule:order-imports',
    description: 'Schedule automatic order imports for users based on their configuration',
)]
class ScheduleOrderImportsCommand extends Command
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $messageBus,
        private UuidService $uuidService,
        private ApiAccessService $apiAccessService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force import even if one is already running')
            ->addOption('user', null, InputOption::VALUE_REQUIRED, 'Schedule import for specific user UUID')
            ->addOption(
                'channel',
                null,
                InputOption::VALUE_REQUIRED,
                'Schedule import for specific channel (shopify, etsy, amazon)'
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Show what would be scheduled without actually doing it'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = $input->getOption('force');
        $userUuid = $input->getOption('user');
        $channelFilter = $input->getOption('channel');
        $dryRun = $input->getOption('dry-run');

        $io->title('Order Import Scheduler');

        // Get users to process
        if ($userUuid) {
            $user = $this->userRepository->findOneBy(['uuid' => $userUuid]);
            if (!$user) {
                $io->error("User with UUID '$userUuid' not found");
                return Command::FAILURE;
            }
            $users = [$user];
        } else {
            // Get all users with API credentials for order platforms
            $users = $this->userRepository->findAll();
        }

        $scheduledCount = 0;
        $skippedCount = 0;

        foreach ($users as $user) {
            $io->section("Processing user: {$user->getEmailAddress()}");

            // Get available channels for this user
            $availableChannels = $this->getAvailableChannelsForUser($user, $channelFilter);
            if (empty($availableChannels)) {
                $io->text('No available channels - skipping');
                $skippedCount++;
                continue;
            }

            // Check if user already has a running import
            if (!$force) {
                $repository = $this->entityManager->getRepository(OrderImportJob::class);
                if ($repository->hasRunningImportForUser($user)) {
                    $io->text('Order import already running - skipping');
                    $skippedCount++;
                    continue;
                }
            }

            // Check if we should schedule an import based on time since last import
            $repository = $this->entityManager->getRepository(OrderImportJob::class);
            $latestImport = $repository->findLatestForUser($user);
            if (!$force && $latestImport && !$this->shouldScheduleImport($latestImport)) {
                $io->text('Too soon since last import - skipping');
                $skippedCount++;
                continue;
            }

            if ($dryRun) {
                $io->text("Would schedule order import for channels: " . implode(', ', $availableChannels));
                $scheduledCount++;
                continue;
            }

            // Schedule the import for each available channel
            try {
                foreach ($availableChannels as $channel) {
                    $job = new OrderImportJob();
                    $job->setUuid($this->uuidService->generateUuid());
                    $job->setUser($user);
                    $job->setFilename("scheduled-$channel-" . date('Y-m-d-H-i-s') . '.json');
                    $job->setImportStrategy('skip');
                    $job->setStatus(OrderImportJob::STATUS_PENDING);

                    $this->entityManager->persist($job);
                    $this->entityManager->flush();

                    // Dispatch to queue with channel information
                    $message = new ProcessOrderImportMessage(
                        $job->getUuid(),
                        $channel,
                        ['strategy' => 'skip', 'limit' => 50, 'max_orders' => 200]
                    );

                    $this->messageBus->dispatch($message);

                    $io->text("✓ Scheduled $channel order import");
                }

                $io->success("Scheduled order imports for channels: " . implode(', ', $availableChannels));
                $scheduledCount++;
            } catch (Exception $e) {
                $io->error("Failed to schedule order import: " . $e->getMessage());
            }
        }

        $io->success("Processed {$scheduledCount} order imports, skipped {$skippedCount} users");

        return Command::SUCCESS;
    }

    /**
     * Get available channels for order import for the given user
     */
    private function getAvailableChannelsForUser($user, ?string $channelFilter = null): array
    {
        $channels = [];

        $availableChannels = ['shopify', 'etsy', 'amazon'];

        if ($channelFilter && !in_array($channelFilter, $availableChannels)) {
            return [];
        }

        foreach ($availableChannels as $channel) {
            // If channel filter is set, only check that specific channel
            if ($channelFilter && $channel !== $channelFilter) {
                continue;
            }

            // Check if user has access to this service AND has actual credentials
            if ($this->apiAccessService->hasAccess($user, $channel) && $this->hasWorkingCredentials($user, $channel)) {
                $channels[] = $channel;
            }
        }

        return $channels;
    }

    /**
     * Check if user has working API credentials for a channel
     */
    private function hasWorkingCredentials($user, string $channel): bool
    {
        switch ($channel) {
            case 'shopify':
                // Check for Shopify credentials in api_credentials table
                $credential = $this->entityManager->getRepository(\App\Entity\ApiCredential::class)->findOneBy([
                    'user' => $user,
                    'service' => \App\Config\ApiServices::SHOPIFY
                ]);
                return $credential !== null;

            case 'etsy':
                // Check for Etsy credentials in api_credentials table
                $credential = $this->entityManager->getRepository(\App\Entity\ApiCredential::class)->findOneBy([
                    'user' => $user,
                    'service' => \App\Config\ApiServices::ETSY
                ]);
                return $credential !== null;

            case 'amazon':
                // Check for Amazon credentials in api_credentials table
                $credential = $this->entityManager->getRepository(\App\Entity\ApiCredential::class)->findOneBy([
                    'user' => $user,
                    'service' => \App\Config\ApiServices::AMAZON
                ]);
                return $credential !== null;

            default:
                return false;
        }
    }

    /**
     * Determine if we should schedule an import based on the last import time
     */
    private function shouldScheduleImport(?OrderImportJob $latestImport): bool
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
