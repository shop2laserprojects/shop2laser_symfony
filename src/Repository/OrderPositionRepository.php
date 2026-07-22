<?php

namespace App\Repository;

use App\Entity\OrderPosition;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OrderPosition>
 */
class OrderPositionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderPosition::class);
    }

    public function findOneByUuidAndUser(string $uuid, User $user): ?OrderPosition
    {
        return $this->createQueryBuilder('op')
            ->andWhere('op.uuid = :uuid')
            ->andWhere('op.user = :user')
            ->setParameter('uuid', $uuid)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find an order position by its UUID
     */
    public function findOneByUuid(string $uuid): ?OrderPosition
    {
        return $this->createQueryBuilder('op')
            ->andWhere('op.uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
