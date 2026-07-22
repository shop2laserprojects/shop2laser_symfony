<?php

namespace App\Repository;

use App\Config\TaskStatuses;
use App\Entity\Task;
use App\Entity\User;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Task>
 */
class TaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Task::class);
    }

    /**
     * Find processed tasks for a user within a specific time period
     *
     * @return Task[] Returns an array of Task objects
     */
    public function findProcessedTasksInPeriod(
        User $user,
        DateTimeInterface $startDate,
        DateTimeInterface $endDate
    ): array {
        return $this->createQueryBuilder('t')
            ->andWhere('t.user_id = :user')
            ->andWhere('t.status = :status')
            ->andWhere('t.processedAt >= :startDate')
            ->andWhere('t.processedAt <= :endDate')
            ->setParameter('user', $user)
            ->setParameter('status', TaskStatuses::Processed->value)
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->getQuery()
            ->getResult();
    }

    public function findOneByUuid(string $uuid): ?Task
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findOneByUuidAndUser(string $uuid, User $user): ?Task
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.uuid = :uuid')
            ->andWhere('t.user_id = :user')
            ->setParameter('uuid', $uuid)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Zählt die Tasks mit einem bestimmten Status für einen User
     */
    public function countTasksByStatusForUser(string $status, User $user): int
    {
        return (int)$this->createQueryBuilder('t')
            ->select('COUNT(t)')
            ->where('t.status = :status')
            ->andWhere('t.user_id = :user')
            ->setParameter('status', $status)
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Ermittelt die nächste Task-Nummer für einen User
     */
    public function getNextTaskNumberForUser(User $user): int
    {
        $result = $this->createQueryBuilder('t')
            ->select('MAX(t.taskNumber)')
            ->where('t.user_id = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();

        return ($result ?? 0) + 1;
    }
}
