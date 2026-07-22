<?php

namespace App\EventListener;

use App\Config\TaskStatuses;
use App\Entity\Task;
use App\Service\UsageService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;

#[AsDoctrineListener(event: Events::preUpdate)]
#[AsDoctrineListener(event: Events::postFlush)]
class TaskStatusChangeListener
{
    /** @var Task[] */
    private array $tasksToProcess = [];

    public function __construct(
        private UsageService $usageService,
        private LoggerInterface $logger
    ) {
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $entity = $args->getObject();

        // Only process Task entities
        if (!$entity instanceof Task) {
            return;
        }

        // Check if the status field was changed
        if (!$args->hasChangedField('status')) {
            return;
        }

        $oldStatus = $args->getOldValue('status');
        $newStatus = $args->getNewValue('status');

        $this->logger->info('[TaskStatusChangeListener] Task status changed', [
            'task_id' => $entity->getUuid(),
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'old_status_type' => get_debug_type($oldStatus),
            'new_status_type' => get_debug_type($newStatus)
        ]);

        // Convert enum to string value if needed (Doctrine returns enum as object in some cases)
        $oldStatusValue = $oldStatus instanceof TaskStatuses ? $oldStatus->value : $oldStatus;
        $newStatusValue = $newStatus instanceof TaskStatuses ? $newStatus->value : $newStatus;

        // Check if status changed to Processed or Transferred from another status
        $targetStatuses = [TaskStatuses::Processed->value, TaskStatuses::Transferred->value];

        if (in_array($newStatusValue, $targetStatuses, true) && !in_array($oldStatusValue, $targetStatuses, true)) {
            $this->tasksToProcess[] = $entity;
            $this->logger->info('[TaskStatusChangeListener] Task marked for processing', [
                'task_id' => $entity->getUuid(),
                'old_status' => $oldStatusValue,
                'new_status' => $newStatusValue
            ]);
        } else {
            $this->logger->info('[TaskStatusChangeListener] Task NOT marked for processing', [
                'task_id' => $entity->getUuid(),
                'old_status_value' => $oldStatusValue,
                'new_status_value' => $newStatusValue,
                'target_statuses' => $targetStatuses
            ]);
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        // Process all tasks that were marked during preUpdate
        if (empty($this->tasksToProcess)) {
            $this->logger->debug('[TaskStatusChangeListener] postFlush: No tasks to process');
            return;
        }

        $this->logger->info('[TaskStatusChangeListener] postFlush: Processing tasks', [
            'count' => count($this->tasksToProcess)
        ]);

        $tasks = $this->tasksToProcess;
        $this->tasksToProcess = [];

        foreach ($tasks as $task) {
            $this->logger->info('[TaskStatusChangeListener] postFlush: Recording usage for task', [
                'task_id' => $task->getUuid()
            ]);
            $this->usageService->recordTaskProcessed($task);
        }
    }
}
