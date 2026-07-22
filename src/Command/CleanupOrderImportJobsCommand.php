<?php

namespace App\Command;

use App\Entity\OrderImportJob;
use App\Repository\OrderImportJobRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:cleanup:order-import-jobs',
    description: 'Clean up old order import jobs to prevent database bloat',
)]
class CleanupOrderImportJobsCommand extends Command
{
    public function __construct(
        private OrderImportJobRepository $jobRepository,
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('days', 'd', InputOption::VALUE_OPTIONAL, 'Delete jobs older than X days', 7)
            ->addOption('keep-per-user', 'k', InputOption::VALUE_OPTIONAL, 'Keep X latest jobs per user', 10)
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Show what would be deleted without actually deleting'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $days = (int)$input->getOption('days');
        $keepPerUser = (int)$input->getOption('keep-per-user');
        $dryRun = $input->getOption('dry-run');

        $io->title('Order Import Jobs Cleanup');

        if ($dryRun) {
            $io->note('DRY RUN MODE - No jobs will actually be deleted');
        }

        $totalDeleted = 0;

        // 1. Delete jobs older than X days
        $cutoffDate = new DateTime("-{$days} days");
        $oldJobs = $this->entityManager->createQueryBuilder()
            ->select('j')
            ->from(OrderImportJob::class, 'j')
            ->where('j.createdAt < :cutoff')
            ->setParameter('cutoff', $cutoffDate)
            ->getQuery()
            ->getResult();

        $io->section("Deleting jobs older than {$days} days (before {$cutoffDate->format('Y-m-d H:i:s')})");
        $io->text("Found " . count($oldJobs) . " old jobs");

        if (!$dryRun && !empty($oldJobs)) {
            foreach ($oldJobs as $job) {
                $this->entityManager->remove($job);
            }
            $this->entityManager->flush();
        }

        $totalDeleted += count($oldJobs);

        // 2. Keep only X latest jobs per user
        $io->section("Keeping only {$keepPerUser} latest jobs per user");

        // Get all users with import jobs
        $usersWithJobs = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT IDENTITY(j.user) as userId')
            ->from(OrderImportJob::class, 'j')
            ->where('j.createdAt >= :cutoff')
            ->setParameter('cutoff', $cutoffDate)
            ->getQuery()
            ->getResult();

        $excessJobsCount = 0;

        foreach ($usersWithJobs as $userRow) {
            $userId = $userRow['userId'];

            // Get jobs for this user, ordered by creation date (newest first)
            $userJobs = $this->entityManager->createQueryBuilder()
                ->select('j')
                ->from(OrderImportJob::class, 'j')
                ->where('j.user = :userId')
                ->andWhere('j.createdAt >= :cutoff')
                ->setParameter('userId', $userId)
                ->setParameter('cutoff', $cutoffDate)
                ->orderBy('j.createdAt', 'DESC')
                ->getQuery()
                ->getResult();

            // If user has more than $keepPerUser jobs, delete the excess
            if (count($userJobs) > $keepPerUser) {
                $excessJobs = array_slice($userJobs, $keepPerUser);
                $excessJobsCount += count($excessJobs);

                $io->text(
                    "User {$userId}: " . count($userJobs) . " jobs, deleting " . count($excessJobs) . " excess jobs"
                );

                if (!$dryRun) {
                    foreach ($excessJobs as $job) {
                        $this->entityManager->remove($job);
                    }
                }
            } else {
                $io->text("User {$userId}: " . count($userJobs) . " jobs (within limit)");
            }
        }

        if (!$dryRun && $excessJobsCount > 0) {
            $this->entityManager->flush();
        }

        $totalDeleted += $excessJobsCount;

        // 3. Clean up stuck jobs (running for more than 2 hours)
        $stuckThreshold = new DateTime('-2 hours');
        $stuckJobs = $this->entityManager->createQueryBuilder()
            ->select('j')
            ->from(OrderImportJob::class, 'j')
            ->where('j.status IN (:statuses)')
            ->andWhere('j.createdAt < :threshold OR j.startedAt < :threshold')
            ->setParameter('statuses', [OrderImportJob::STATUS_PENDING, OrderImportJob::STATUS_RUNNING])
            ->setParameter('threshold', $stuckThreshold)
            ->getQuery()
            ->getResult();

        if (!empty($stuckJobs)) {
            $io->section("Marking stuck jobs as failed");
            $io->text("Found " . count($stuckJobs) . " stuck jobs (running for more than 2 hours)");

            if (!$dryRun) {
                foreach ($stuckJobs as $job) {
                    $job->setStatus(OrderImportJob::STATUS_FAILED);
                    $job->setCompletedAt(new DateTime());
                    $job->setErrorMessage('Job timeout - marked as failed by cleanup command');
                }
                $this->entityManager->flush();
            }
        }

        // Summary
        $io->success([
            'Cleanup completed!',
            "Jobs deleted by age: " . count($oldJobs),
            "Excess jobs deleted: {$excessJobsCount}",
            "Total jobs deleted: {$totalDeleted}",
            "Stuck jobs marked as failed: " . count($stuckJobs),
        ]);

        return Command::SUCCESS;
    }
}
