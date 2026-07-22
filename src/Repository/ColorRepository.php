<?php

namespace App\Repository;

use App\Entity\Color;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Color>
 */
class ColorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Color::class);
    }

    /**
     * Find all colors accessible by a user (their own colors + system colors)
     */
    public function findAccessibleColors(?User $user = null): array
    {
        $qb = $this->createQueryBuilder('c')
            ->orderBy('c.code', 'ASC');

        if ($user) {
            $qb->andWhere('c.user IS NULL OR c.user = :user')
                ->setParameter('user', $user);
        } else {
            // Only system colors for non-logged-in users
            $qb->andWhere('c.user IS NULL');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Find colors by user
     */
    public function findByUser(User $user): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.user = :user')
            ->setParameter('user', $user)
            ->orderBy('c.code', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Find system colors (no user assigned)
     */
    public function findSystemColors(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.user IS NULL')
            ->orderBy('c.code', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Check if a code already exists
     */
    public function isCodeExists(string $code, ?string $excludeUuid = null): bool
    {
        $qb = $this->createQueryBuilder('c')
            ->select('COUNT(c.uuid)')
            ->where('c.code = :code')
            ->setParameter('code', $code);

        if ($excludeUuid) {
            $qb->andWhere('c.uuid != :uuid')
                ->setParameter('uuid', $excludeUuid);
        }

        return (int)$qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Generate a unique code based on existing ones
     */
    public function generateUniqueCode(string $baseCode): string
    {
        $code = $baseCode;
        $counter = 1;

        while ($this->isCodeExists($code)) {
            $code = $baseCode . '_' . $counter;
            $counter++;
        }

        return $code;
    }

    /**
     * Get colors as associative array for forms
     */
    public function getColorsForForm(?User $user = null): array
    {
        $colors = $this->findAccessibleColors($user);
        $result = [];

        foreach ($colors as $color) {
            $result[$color->getName() . ' (' . $color->getCode() . ')'] = $color->getCode();
        }

        return $result;
    }

    /**
     * Get color map (code => hex value)
     */
    public function getColorMap(?User $user = null): array
    {
        $colors = $this->findAccessibleColors($user);
        $map = [];

        foreach ($colors as $color) {
            $map[$color->getCode()] = $color->getHexValue();
        }

        return $map;
    }
}
