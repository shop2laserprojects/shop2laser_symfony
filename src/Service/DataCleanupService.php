<?php

namespace App\Service;

use App\Config\OrderStatuses;
use App\Config\TaskStatuses;
use App\Entity\User;
use App\Repository\OrderRepository;
use App\Repository\TaskRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;

class DataCleanupService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderRepository $orderRepository,
        private TaskRepository $taskRepository,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Clean up old data for a specific user
     */
    public function cleanupUserData(User $user): array
    {
        $this->logger->info('Starting data cleanup for user', ['user_id' => $user->getUuid()]);

        // 1. Collect statistics before deletion
        $stats = $this->collectUsageStats($user);

        $this->logger->info('Collected usage statistics', [
            'user_id' => $user->getUuid(),
            'stats' => $stats
        ]);

        // 2. Delete the actual data
        $deletionResults = [
            'laserJobsDeleted' => $this->deleteOldLaserJobs($user),
            'ordersDeleted' => $this->deleteOldOrders($user)
        ];

        $this->logger->info('Completed data cleanup for user', [
            'user_id' => $user->getUuid(),
            'results' => $deletionResults
        ]);

        return array_merge($stats, $deletionResults);
    }

    /**
     * Clean up data for all users
     */
    public function cleanupAllUsers(): array
    {
        $userRepository = $this->entityManager->getRepository(User::class);
        $users = $userRepository->findAll();

        $totalResults = [
            'usersProcessed' => 0,
            'totalLaserJobsDeleted' => 0,
            'totalOrdersDeleted' => 0,
            'totalEngravingsProcessed' => 0
        ];

        foreach ($users as $user) {
            try {
                $userResults = $this->cleanupUserData($user);

                $totalResults['usersProcessed']++;
                $totalResults['totalLaserJobsDeleted'] += $userResults['laserJobsDeleted'];
                $totalResults['totalOrdersDeleted'] += $userResults['ordersDeleted'];
                $totalResults['totalEngravingsProcessed'] += $userResults['engravingsCount'];

            } catch (Exception $e) {
                $this->logger->error('Failed to cleanup data for user', [
                    'user_id' => $user->getUuid(),
                    'error' => $e->getMessage()
                ]);
            }
        }

        return $totalResults;
    }

    /**
     * Collect usage statistics before deletion
     */
    private function collectUsageStats(User $user): array
    {
        $laserJobCutoffDate = new DateTime();
        $laserJobCutoffDate->modify('-' . $user->getLaserJobRetentionDays() . ' days');

        $orderCutoffDate = new DateTime();
        $orderCutoffDate->modify('-' . $user->getOrderRetentionDays() . ' days');

        // Count laser jobs (tasks) to be deleted
        $laserJobsToDelete = $this->taskRepository->createQueryBuilder('t')
            ->select('COUNT(t.uuid)')
            ->where('t.user_id = :user')
            ->andWhere('t.status = :status')
            ->andWhere('t.processedAt IS NOT NULL')
            ->andWhere('t.processedAt < :cutoffDate')
            ->setParameter('user', $user)
            ->setParameter('status', TaskStatuses::Processed)
            ->setParameter('cutoffDate', $laserJobCutoffDate)
            ->getQuery()
            ->getSingleScalarResult();

        // Count orders to be deleted
        $ordersToDelete = $this->orderRepository->createQueryBuilder('o')
            ->select('COUNT(o.uuid)')
            ->where('o.User = :user')
            ->andWhere('o.status = :status')
            ->andWhere('o.mtime < :cutoffDate')
            ->setParameter('user', $user)
            ->setParameter('status', OrderStatuses::Processed)
            ->setParameter('cutoffDate', $orderCutoffDate)
            ->getQuery()
            ->getSingleScalarResult();

        // Count engravings (this is a simplified count - you may need to adjust based on your business logic)
        // For now, we'll assume each processed task represents one engraving
        $engravingsCount = $this->taskRepository->createQueryBuilder('t')
            ->select('COUNT(t.uuid)')
            ->where('t.user_id = :user')
            ->andWhere('t.status = :status')
            ->andWhere('t.processedAt IS NOT NULL')
            ->andWhere('t.processedAt < :cutoffDate')
            ->setParameter('user', $user)
            ->setParameter('status', TaskStatuses::Processed)
            ->setParameter('cutoffDate', $laserJobCutoffDate)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'laserJobsProcessed' => (int)$laserJobsToDelete,
            'ordersProcessed' => (int)$ordersToDelete,
            'engravingsCount' => (int)$engravingsCount,
            'laserJobCutoffDate' => $laserJobCutoffDate,
            'orderCutoffDate' => $orderCutoffDate
        ];
    }

    /**
     * Delete old laser jobs (tasks)
     */
    private function deleteOldLaserJobs(User $user): int
    {
        $cutoffDate = new DateTime();
        $cutoffDate->modify('-' . $user->getLaserJobRetentionDays() . ' days');

        // Find tasks to delete
        $tasksToDelete = $this->taskRepository->createQueryBuilder('t')
            ->where('t.user_id = :user')
            ->andWhere('t.status = :status')
            ->andWhere('t.processedAt IS NOT NULL')
            ->andWhere('t.processedAt < :cutoffDate')
            ->setParameter('user', $user)
            ->setParameter('status', TaskStatuses::Processed)
            ->setParameter('cutoffDate', $cutoffDate)
            ->getQuery()
            ->getResult();

        $deletedCount = 0;
        foreach ($tasksToDelete as $task) {
            // Remove all order positions associated with this task first
            $task->removeAllOrderPositions();

            $this->entityManager->remove($task);
            $deletedCount++;
        }

        if ($deletedCount > 0) {
            $this->entityManager->flush();
        }

        $this->logger->info('Deleted old laser jobs', [
            'user_id' => $user->getUuid(),
            'deleted_count' => $deletedCount,
            'cutoff_date' => $cutoffDate->format('Y-m-d H:i:s')
        ]);

        return $deletedCount;
    }

    /**
     * Delete old orders
     */
    private function deleteOldOrders(User $user): int
    {
        $cutoffDate = new DateTime();
        $cutoffDate->modify('-' . $user->getOrderRetentionDays() . ' days');

        // Find orders to delete
        $ordersToDelete = $this->orderRepository->createQueryBuilder('o')
            ->where('o.User = :user')
            ->andWhere('o.status = :status')
            ->andWhere('o.mtime < :cutoffDate')
            ->setParameter('user', $user)
            ->setParameter('status', OrderStatuses::Processed)
            ->setParameter('cutoffDate', $cutoffDate)
            ->getQuery()
            ->getResult();

        $deletedCount = 0;
        foreach ($ordersToDelete as $order) {
            // Order positions will be deleted automatically due to cascade settings
            $this->entityManager->remove($order);
            $deletedCount++;
        }

        if ($deletedCount > 0) {
            $this->entityManager->flush();
        }

        $this->logger->info('Deleted old orders', [
            'user_id' => $user->getUuid(),
            'deleted_count' => $deletedCount,
            'cutoff_date' => $cutoffDate->format('Y-m-d H:i:s')
        ]);

        return $deletedCount;
    }
}
