<?php

namespace App\Repository;

use App\Entity\Font;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class FontRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Font::class);
    }

    /**
     * Prüft, ob ein Schriftname für einen Benutzer bereits existiert
     */
    public function isNameExistsForUser(string $name, User $user, ?string $excludeUuid = null): bool
    {
        $qb = $this->createQueryBuilder('f')
            ->select('COUNT(f.uuid)')
            ->where('f.name = :name')
            ->andWhere('f.user = :user')
            ->setParameter('name', $name)
            ->setParameter('user', $user);

        // Beim Bearbeiten die aktuelle Schrift ausschließen
        if ($excludeUuid) {
            $qb->andWhere('f.uuid != :excludeUuid')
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
