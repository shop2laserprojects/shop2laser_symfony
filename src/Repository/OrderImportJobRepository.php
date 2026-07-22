<?php

namespace App\Repository;

use App\Entity\OrderImportJob;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OrderImportJob>
 */
class OrderImportJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderImportJob::class);
    }

    /**
     * Find the latest import job for a specific user
     */
    public function findLatestForUser(User $user): ?OrderImportJob
    {
        return $this->createQueryBuilder('j')
            ->andWhere('j.user = :user')
            ->setParameter('user', $user)
            ->orderBy('j.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Check if user has a running import job
     */
    public function hasRunningImportForUser(User $user): bool
    {
        $count = $this->createQueryBuilder('j')
            ->select('COUNT(j.uuid)')
            ->andWhere('j.user = :user')
            ->andWhere('j.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', [OrderImportJob::STATUS_PENDING, OrderImportJob::STATUS_RUNNING])
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    /**
     * Get import history for a user
     */
    public function findHistoryForUser(User $user, int $limit = 10): array
    {
        return $this->createQueryBuilder('j')
            ->andWhere('j.user = :user')
            ->setParameter('user', $user)
            ->orderBy('j.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Find jobs by status
     */
    public function findByStatus(string $status): array
    {
        return $this->createQueryBuilder('j')
            ->andWhere('j.status = :status')
            ->setParameter('status', $status)
            ->orderBy('j.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
