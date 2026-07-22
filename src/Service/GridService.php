<?php

namespace App\Service;

use App\Entity\Grid;
use App\Repository\TaskRepository;

class GridService
{
    private TaskRepository $taskRepository;

    public function __construct(TaskRepository $taskRepository)
    {
        $this->taskRepository = $taskRepository;
    }

    public function isGridReferenced(Grid $grid): bool
    {
        $count = $this->taskRepository->createQueryBuilder('t')
            ->where('t.grid_id = :grid')
            ->setParameter('grid', $grid)
            ->getQuery()
            ->getScalarResult();

        return count($count) > 0;
    }
}
