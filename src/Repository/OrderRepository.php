<?php

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Holt alle eindeutigen Bestellkanäle
     * @param User $user
     * @return array
     */
    public function findDistinctChannels(User $user): array
    {
        return $this->createQueryBuilder('o')
            ->select('DISTINCT o.channel')
            ->andWhere('o.User = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleColumnResult();
    }

    public function findOneByUuidAndUser(string $uuid, User $user): ?Order
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.uuid = :uuid')
            ->andWhere('o.User = :user')
            ->setParameter('uuid', $uuid)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find an order by its UUID
     */
    public function findOneByUuid(string $uuid): ?Order
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Zählt die Bestellungen mit einem bestimmten Status
     */
    public function countOrdersByStatusForUser(string $status, User $user): int
    {
        return (int)$this->createQueryBuilder('o')
            ->select('COUNT(o)')
            ->where('o.status = :status')
            ->andWhere('o.User = :user')
            ->setParameter('status', $status)
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Zählt die Bestellungen gruppiert nach Status für einen Benutzer
     */
    public function countOrdersByStatusGroupedForUser(User $user): array
    {
        $result = $this->createQueryBuilder('o')
            ->select('o.status, COUNT(o) as count')
            ->where('o.User = :user')
            ->setParameter('user', $user)
            ->groupBy('o.status')
            ->getQuery()
            ->getResult();

        // Konvertiere das Ergebnis in ein assoziatives Array
        $counts = [];
        foreach ($result as $row) {
            // Das status Feld ist ein OrderStatuses Enum, wir brauchen den value
            $statusValue = $row['status']->value;
            $counts[$statusValue] = (int)$row['count'];
        }

        return $counts;
    }
}
