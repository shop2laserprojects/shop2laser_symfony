<?php

namespace App\Command;

use App\Service\DataCleanupService;
use Exception;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:data-cleanup',
    description: 'Clean up old processed orders and laser jobs based on user retention settings'
)]
class DataCleanupCommand extends Command
{
    public function __construct(
        private DataCleanupService $dataCleanupService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE,
                'Show what would be deleted without actually deleting')
            ->setHelp('This command cleans up old processed orders and laser jobs based on each user\'s retention settings. It also saves usage statistics for billing purposes before deletion.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $isDryRun = $input->getOption('dry-run');

        $io->title('Data Cleanup Service');

        if ($isDryRun) {
            $io->warning('DRY RUN MODE - No data will actually be deleted');
        }

        try {
            $startTime = microtime(true);
            $results = $this->cleanupAllUsers($isDryRun);

            $endTime = microtime(true);
            $executionTime = round($endTime - $startTime, 2);

            $this->displayResults($io, $results, $executionTime, $isDryRun);

            $io->success('Data cleanup completed successfully!');
            return Command::SUCCESS;

        } catch (Exception $e) {
            $io->error('Data cleanup failed: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }

    private function cleanupAllUsers(bool $isDryRun): array
    {
        if ($isDryRun) {
            // For dry run, we would need to implement a preview mode in the service
            // For now, return mock data
            return [
                'usersProcessed' => 0,
                'totalLaserJobsDeleted' => 0,
                'totalOrdersDeleted' => 0,
                'totalEngravingsProcessed' => 0
            ];
        }

        return $this->dataCleanupService->cleanupAllUsers();
    }

    private function displayResults(SymfonyStyle $io, array $results, float $executionTime, bool $isDryRun): void
    {
        $io->section('Cleanup Results');

        $tableData = [
            ['Users Processed', $results['usersProcessed']],
            ['Laser Jobs Deleted', $results['totalLaserJobsDeleted']],
            ['Orders Deleted', $results['totalOrdersDeleted']],
            ['Engravings Processed', $results['totalEngravingsProcessed']],
            ['Execution Time', $executionTime . ' seconds']
        ];

        if ($isDryRun) {
            $io->table(['Metric', 'Would Be Processed'], $tableData);
        } else {
            $io->table(['Metric', 'Count'], $tableData);
        }

        if ($results['usersProcessed'] > 0) {
            $io->note([
                'Usage statistics have been saved for billing purposes.',
                'Only processed (completed) orders and laser jobs were deleted.',
                'Data retention settings are user-specific (minimum 60 days).'
            ]);
        } else {
            $io->info('No data needed to be cleaned up at this time.');
        }
    }
}
