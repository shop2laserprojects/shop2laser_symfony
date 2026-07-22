<?php

namespace App\Repository;

use App\Entity\UsageEvent;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<UsageEvent>
 */
class UsageEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UsageEvent::class);
    }

    /**
     * Sum engravings for a user within a date range
     */
    public function sumEngravings(User $user, \DateTimeInterface $startDate, \DateTimeInterface $endDate): int
    {
        $result = $this->createQueryBuilder('ue')
            ->select('SUM(ue.engravingsCount) as total')
            ->where('ue.user = :user')
            ->andWhere('ue.occurredAt >= :startDate')
            ->andWhere('ue.occurredAt <= :endDate')
            ->setParameter('user', $user)
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->getQuery()
            ->getSingleScalarResult();

        return (int)($result ?? 0);
    }

    /**
     * Find unreported events for a specific date
     */
    public function findUnreportedForDate(\DateTimeInterface $date): array
    {
        $startOfDay = (clone $date)->setTime(0, 0, 0);
        $endOfDay = (clone $date)->setTime(23, 59, 59);

        return $this->createQueryBuilder('ue')
            ->where('ue.stripeReported = false')
            ->andWhere('ue.occurredAt >= :startOfDay')
            ->andWhere('ue.occurredAt <= :endOfDay')
            ->setParameter('startOfDay', $startOfDay)
            ->setParameter('endOfDay', $endOfDay)
            ->orderBy('ue.user', 'ASC')
            ->addOrderBy('ue.occurredAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find unreported events for a user on a specific date
     */
    public function findUnreportedForUserAndDate(User $user, \DateTimeInterface $date): array
    {
        $startOfDay = (clone $date)->setTime(0, 0, 0);
        $endOfDay = (clone $date)->setTime(23, 59, 59);

        return $this->createQueryBuilder('ue')
            ->where('ue.user = :user')
            ->andWhere('ue.stripeReported = false')
            ->andWhere('ue.occurredAt >= :startOfDay')
            ->andWhere('ue.occurredAt <= :endOfDay')
            ->setParameter('user', $user)
            ->setParameter('startOfDay', $startOfDay)
            ->setParameter('endOfDay', $endOfDay)
            ->orderBy('ue.occurredAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Mark events as reported for a user on a specific date
     */
    public function markAsReported(User $user, \DateTimeInterface $date): int
    {
        $startOfDay = (clone $date)->setTime(0, 0, 0);
        $endOfDay = (clone $date)->setTime(23, 59, 59);

        return $this->createQueryBuilder('ue')
            ->update()
            ->set('ue.stripeReported', 'true')
            ->set('ue.stripeReportedAt', ':reportedAt')
            ->where('ue.user = :user')
            ->andWhere('ue.stripeReported = false')
            ->andWhere('ue.occurredAt >= :startOfDay')
            ->andWhere('ue.occurredAt <= :endOfDay')
            ->setParameter('user', $user)
            ->setParameter('startOfDay', $startOfDay)
            ->setParameter('endOfDay', $endOfDay)
            ->setParameter('reportedAt', new \DateTime())
            ->getQuery()
            ->execute();
    }

    /**
     * Get usage statistics for a user within a date range
     */
    public function getUsageStats(User $user, \DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        $result = $this->createQueryBuilder('ue')
            ->select('COUNT(ue.uuid) as eventCount')
            ->addSelect('SUM(ue.engravingsCount) as totalEngravings')
            ->addSelect('AVG(ue.engravingsCount) as avgEngravingsPerEvent')
            ->addSelect('MIN(ue.occurredAt) as firstEvent')
            ->addSelect('MAX(ue.occurredAt) as lastEvent')
            ->where('ue.user = :user')
            ->andWhere('ue.occurredAt >= :startDate')
            ->andWhere('ue.occurredAt <= :endDate')
            ->setParameter('user', $user)
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->getQuery()
            ->getSingleResult();

        return [
            'eventCount' => (int)($result['eventCount'] ?? 0),
            'totalEngravings' => (int)($result['totalEngravings'] ?? 0),
            'avgEngravingsPerEvent' => (float)($result['avgEngravingsPerEvent'] ?? 0),
            'firstEvent' => $result['firstEvent'],
            'lastEvent' => $result['lastEvent'],
        ];
    }

    /**
     * Find events by task ID
     */
    public function findByTaskId(Uuid $taskId): array
    {
        return $this->createQueryBuilder('ue')
            ->where('ue.taskId = :taskId')
            ->setParameter('taskId', $taskId)
            ->orderBy('ue.occurredAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Get users with unreported usage for a specific date
     */
    public function getUsersWithUnreportedUsage(\DateTimeInterface $date): array
    {
        $startOfDay = (clone $date)->setTime(0, 0, 0);
        $endOfDay = (clone $date)->setTime(23, 59, 59);

        return $this->createQueryBuilder('ue')
            ->select('DISTINCT u.uuid')
            ->join('ue.user', 'u')
            ->where('ue.stripeReported = false')
            ->andWhere('ue.occurredAt >= :startOfDay')
            ->andWhere('ue.occurredAt <= :endOfDay')
            ->setParameter('startOfDay', $startOfDay)
            ->setParameter('endOfDay', $endOfDay)
            ->getQuery()
            ->getArrayResult();
    }

    /**
     * Get total unreported usage count for a user on a date
     */
    public function getTotalUnreportedUsage(User $user, \DateTimeInterface $date): int
    {
        $startOfDay = (clone $date)->setTime(0, 0, 0);
        $endOfDay = (clone $date)->setTime(23, 59, 59);

        $result = $this->createQueryBuilder('ue')
            ->select('SUM(ue.engravingsCount) as total')
            ->where('ue.user = :user')
            ->andWhere('ue.stripeReported = false')
            ->andWhere('ue.occurredAt >= :startOfDay')
            ->andWhere('ue.occurredAt <= :endOfDay')
            ->setParameter('user', $user)
            ->setParameter('startOfDay', $startOfDay)
            ->setParameter('endOfDay', $endOfDay)
            ->getQuery()
            ->getSingleScalarResult();

        return (int)($result ?? 0);
    }
}
