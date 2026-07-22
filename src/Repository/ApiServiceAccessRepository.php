<?php

namespace App\Repository;

use App\Entity\ApiServiceAccess;
use App\Entity\User;
use DateTime;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiServiceAccess>
 */
class ApiServiceAccessRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiServiceAccess::class);
    }

    /**
     * Find active manual access grants for a user
     */
    public function findActiveAccessForUser(User $user): array
    {
        $now = new DateTime();

        return $this->createQueryBuilder('a')
            ->where('a.user = :user')
            ->andWhere('(a.expiresAt IS NULL OR a.expiresAt > :now)')
            ->setParameter('user', $user)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }

    /**
     * Check if a user has manual access to a specific service
     */
    public function hasManualAccess(User $user, string $service): bool
    {
        $now = new DateTime();

        $result = $this->createQueryBuilder('a')
            ->select('COUNT(a.uuid)')
            ->where('a.user = :user')
            ->andWhere('a.service = :service')
            ->andWhere('(a.expiresAt IS NULL OR a.expiresAt > :now)')
            ->setParameter('user', $user)
            ->setParameter('service', $service)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult();

        return $result > 0;
    }
}
