<?php

namespace App\Repository;

use App\Entity\Image;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ImageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Image::class);
    }

    /**
     * Prüft, ob ein Bildname für einen Benutzer bereits existiert
     */
    public function isNameExistsForUser(string $name, User $user, ?string $excludeUuid = null): bool
    {
        $qb = $this->createQueryBuilder('i')
            ->select('COUNT(i.uuid)')
            ->where('i.name = :name')
            ->andWhere('i.user = :user')
            ->setParameter('name', $name)
            ->setParameter('user', $user);

        // Beim Bearbeiten das aktuelle Bild ausschließen
        if ($excludeUuid) {
            $qb->andWhere('i.uuid != :excludeUuid')
                ->setParameter('excludeUuid', $excludeUuid);
        }

        return $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Generiert einen eindeutigen Namen basierend auf dem gewünschten Namen
     */
    public function generateUniqueName(string $baseName, User $user, ?string $excludeUuid = null): string
    {
        $name = $baseName;
        $counter = 1;

        while ($this->isNameExistsForUser($name, $user, $excludeUuid)) {
            $name = $baseName . ' (' . $counter . ')';
            $counter++;
        }

        return $name;
    }
}
