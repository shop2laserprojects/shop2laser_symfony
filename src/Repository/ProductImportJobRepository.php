<?php

namespace App\Repository;

use App\Entity\ProductImportJob;
use App\Entity\User;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProductImportJob>
 *
 * @method ProductImportJob|null find($id, $lockMode = null, $lockVersion = null)
 * @method ProductImportJob|null findOneBy(array $criteria, array $orderBy = null)
 * @method ProductImportJob[]    findAll()
 * @method ProductImportJob[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ProductImportJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProductImportJob::class);
    }

    /**
     * Find the latest import job for a user
     */
    public function findLatestForUser(User $user): ?ProductImportJob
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
    public function hasRunningJobForUser(User $user): bool
    {
        $count = $this->createQueryBuilder('j')
            ->select('COUNT(j.uuid)')
            ->andWhere('j.user = :user')
            ->andWhere('j.status IN (:statuses)')
            ->setParameter('user', $user)
            ->setParameter('statuses', [ProductImportJob::STATUS_PENDING, ProductImportJob::STATUS_RUNNING])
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
     * Find jobs that have been running for too long (stuck jobs)
     */
    public function findStuckJobs(DateTimeInterface $threshold): array
    {
        return $this->createQueryBuilder('j')
            ->andWhere('j.status = :status')
            ->andWhere('j.startedAt < :threshold')
            ->setParameter('status', ProductImportJob::STATUS_RUNNING)
            ->setParameter('threshold', $threshold)
            ->getQuery()
            ->getResult();
    }
}
