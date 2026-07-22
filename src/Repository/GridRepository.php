<?php

namespace App\Repository;

use App\Entity\Grid;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Grid>
 */
class GridRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Grid::class);
    }

    /**
     * Findet alle Grids eines Benutzers, die mindestens ein verknüpftes Produkt haben
     *
     * @param User $user
     * @return Grid[]
     */
    public function findGridsWithProducts(User $user): array
    {
        return $this->createQueryBuilder('g')
            ->innerJoin('g.product_id', 'p')
            ->where('g.user_id = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }
}
