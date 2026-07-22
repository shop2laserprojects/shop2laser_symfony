<?php

namespace App\Repository;

use App\Entity\Laser;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Laser>
 *
 * @method Laser|null find($id, $lockMode = null, $lockVersion = null)
 * @method Laser|null findOneBy(array $criteria, array $orderBy = null)
 * @method Laser[]    findAll()
 * @method Laser[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class LaserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Laser::class);
    }

    /**
     * Findet alle Laser eines bestimmten Benutzers
     */
    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.user_id = :user')
            ->setParameter('user', $user)
            ->orderBy('l.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Findet einen Laser eines bestimmten Benutzers anhand seiner UUID
     */
    public function findOneByUuidAndUser(string $uuid, User $user): ?Laser
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.uuid = :uuid')
            ->andWhere('l.user_id = :user')
            ->setParameter('uuid', $uuid)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Findet einen Laser anhand seiner UUID
     */
    public function findOneByUuid(string $uuid): ?Laser
    {
        return $this->createQueryBuilder('l')
            ->andWhere('l.uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Findet alle Hot Folder, die mehrfach verwendet werden für einen bestimmten Benutzer
     */
    public function findDuplicateExportFolders(User $user): array
    {
        $result = $this->createQueryBuilder('l')
            ->select('l.exportFolder, COUNT(l.exportFolder) as folder_count')
            ->andWhere('l.user_id = :user')
            ->setParameter('user', $user)
            ->groupBy('l.exportFolder')
            ->having('COUNT(l.exportFolder) > 1')
            ->getQuery()
            ->getResult();

        // Extrahiere nur die Folder-Namen
        return array_column($result, 'exportFolder');
    }
}
