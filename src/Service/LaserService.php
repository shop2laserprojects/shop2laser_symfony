<?php

namespace App\Service;

use App\Entity\Laser;
use App\Repository\GridRepository;

class LaserService
{
    private GridRepository $gridRepository;

    public function __construct(GridRepository $gridRepository)
    {
        $this->gridRepository = $gridRepository;
    }

    public function isLaserReferenced(Laser $laser): bool
    {
        // Prüfen, ob der Laser von Grids verwendet wird
        $count = $this->gridRepository->createQueryBuilder('g')
            ->where('g.laser_id = :laser')
            ->setParameter('laser', $laser)
            ->getQuery()
            ->getScalarResult();

        return count($count) > 0;
    }
}
