<?php

namespace App\Service;

use App\Entity\Task;
use App\Entity\User;
use App\Entity\UsageEvent;
use App\Repository\UsageEventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class UsageService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UsageEventRepository $usageEventRepository,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Central counting logic: Count engravings for a task
     * One engraving = One side of an order position
     */
    public function countEngravingsForTask(Task $task): int
    {
        $count = 0;
        foreach ($task->getOrderPositions() as $orderPosition) {
            $count += $orderPosition->getSides();
        }

        return $count;
    }

    /**
     * Record usage event when a task is processed
     */
    public function recordTaskProcessed(Task $task): void
    {
        try {
            $engravingsCount = $this->countEngravingsForTask($task);

            if ($engravingsCount === 0) {
                $this->logger->info('Task has no engravings to record', [
                    'task_id' => $task->getUuid(),
                    'user_id' => $task->getUser()->getUuid()
                ]);
                return;
            }

            $event = new UsageEvent();
            $event->setUser($task->getUser());
            $event->setTask($task);
            $event->setEngravingsCount($engravingsCount);
            $event->setOccurredAt($task->getProcessedAt() ?? new \DateTime());

            $this->entityManager->persist($event);
            $this->entityManager->flush();

            $this->logger->info('Usage event recorded', [
                'event_id' => $event->getUuid(),
                'task_id' => $task->getUuid(),
                'user_id' => $task->getUser()->getUuid(),
                'engravings_count' => $engravingsCount
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Failed to record usage event', [
                'task_id' => $task->getUuid(),
                'user_id' => $task->getUser()->getUuid(),
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Get current month usage for a user based on subscription period
     */
    public function getCurrentMonthUsage(User $user): int
    {
        $subscription = $user->getSubscription();
        if (!$subscription) {
            return 0;
        }

        $startDate = $subscription->getCurrentPeriodStart();
        $endDate = $subscription->getCurrentPeriodEnd();

        if (!$startDate || !$endDate) {
            return 0;
        }

        return $this->usageEventRepository->sumEngravings($user, $startDate, $endDate);
    }

    /**
     * Get remaining engravings for a user
     */
    public function getRemainingEngravings(User $user): int
    {
        $subscription = $user->getSubscription();
        if (!$subscription) {
            return 0;
        }

        // If unlimited plan, return large number
        if ($subscription->hasUnlimitedEngravings()) {
            return 999999;
        }

        $currentUsage = $this->getCurrentMonthUsage($user);
        $limit = $subscription->getPlan()->getIncludedEngravings();

        return max(0, $limit - $currentUsage);
    }

    /**
     * Get daily usage for a specific user and date
     */
    public function getDailyUsage(User $user, \DateTimeInterface $date): int
    {
        $startDate = clone $date;
        $startDate->setTime(0, 0, 0);

        $endDate = clone $date;
        $endDate->setTime(23, 59, 59);

        return $this->usageEventRepository->sumEngravings($user, $startDate, $endDate);
    }

    /**
     * Get monthly usage for a specific user, year and month
     */
    public function getMonthlyUsage(User $user, int $year, int $month): int
    {
        $startDate = new \DateTime(sprintf('%d-%02d-01 00:00:00', $year, $month));
        $endDate = clone $startDate;
        $endDate->modify('last day of this month')->setTime(23, 59, 59);

        return $this->usageEventRepository->sumEngravings($user, $startDate, $endDate);
    }
}
