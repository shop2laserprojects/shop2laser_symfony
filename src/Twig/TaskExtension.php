<?php

namespace App\Twig;

use App\Config\TaskStatuses;
use App\Repository\TaskRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;

class TaskExtension extends AbstractExtension implements GlobalsInterface
{
    public function __construct(
        private TaskRepository $taskRepository,
        private Security $security
    ) {
    }

    public function getGlobals(): array
    {
        $user = $this->security->getUser();
        if (!$user) {
            return ['tasks_to_process_count' => 0];
        }

        $tasksToProcessCount = $this->taskRepository->countTasksByStatusForUser(
            TaskStatuses::ToProcess->value,
            $user
        );

        return ['tasks_to_process_count' => $tasksToProcessCount];
    }
}
