<?php

namespace App\Service;

use App\Config\OrderStatuses;
use App\Config\TaskStatuses;
use App\Entity\Grid;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\Task;
use App\Entity\User;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class TaskService
{
    private EntityManagerInterface $entityManager;
    private UuidService $uuidService;
    private LoggerInterface $logger;

    public function __construct(
        EntityManagerInterface $entityManager,
        UuidService $uuidService,
        LoggerInterface $logger
    ) {
        $this->entityManager = $entityManager;
        $this->uuidService = $uuidService;
        $this->logger = $logger;
    }

    public function isTaskDeletable(Task $task): bool
    {
        return $task->getStatus() === TaskStatuses::ToProcess;
    }

    /**
     * Creates tasks with automatic splitting if grid capacity is exceeded
     *
     * @param User $user
     * @param Grid $grid
     * @param array $orderPositions
     * @param TaskStatuses $status
     * @return array Array of created tasks
     */
    public function createTasksWithAutoSplit(
        User $user,
        Grid $grid,
        array $orderPositions,
        TaskStatuses $status = TaskStatuses::ToProcess
    ): array {
        if (empty($orderPositions)) {
            return [];
        }

        // Calculate maximum positions per task based on grid capacity
        $maxPositionsPerTask = $grid->getColumnsMax() * $grid->getRowsMax();

        if (count($orderPositions) <= $maxPositionsPerTask) {
            // Normal task creation - no splitting needed
            $task = $this->createTask($user, $grid, $orderPositions, $status);
            return $task !== null ? [$task] : [];
        }

        // Automatic splitting required
        $chunks = array_chunk($orderPositions, $maxPositionsPerTask);
        $createdTasks = [];

        foreach ($chunks as $chunk) {
            $task = $this->createTask($user, $grid, $chunk, $status);
            if ($task !== null) {
                $createdTasks[] = $task;
            }
        }

        $this->logger->info('Tasks created with automatic splitting', [
            'user_id' => $user->getUuid(),
            'grid_id' => $grid->getUuid(),
            'total_positions' => count($orderPositions),
            'max_positions_per_task' => $maxPositionsPerTask,
            'tasks_created' => count($createdTasks)
        ]);

        return $createdTasks;
    }

    /**
     * Creates a new task with the given order positions and updates order statuses.
     * Returns null if no valid positions could be added.
     */
    public function createTask(
        User $user,
        Grid $grid,
        array $orderPositions,
        TaskStatuses $status = TaskStatuses::ToProcess
    ): ?Task
    {
        $task = new Task();
        $task->setUuid($this->uuidService->generateUuid());
        $task->setUserId($user);
        $task->setGridId($grid);
        $task->setStatus($status);

        // Set the next task number for this user
        $taskRepository = $this->entityManager->getRepository(Task::class);
        $nextTaskNumber = $taskRepository->getNextTaskNumberForUser($user);
        $task->setTaskNumber($nextTaskNumber);

        $now = new DateTime();
        $task->setCtime($now);
        $task->setMtime($now);

        // Add order positions to task
        foreach ($orderPositions as $orderPosition) {
            if (!$orderPosition instanceof OrderPosition) {
                continue;
            }

            // Verify the order position belongs to the user
            if ($orderPosition->getUserId() !== $user) {
                $this->logger->warning('Attempted to add order position from different user to task', [
                    'task_user_id' => $user->getUuid(),
                    'position_user_id' => $orderPosition->getUserId()?->getUuid(),
                    'position_id' => $orderPosition->getUuid()
                ]);
                continue;
            }

            $task->addOrderPosition($orderPosition);
        }

        if ($task->getOrderPositions()->isEmpty()) {
            $this->logger->warning('createTask: Keine Positionen für Task – Task wird nicht angelegt', [
                'user_id' => $user->getUuid(),
                'grid_id' => $grid->getUuid(),
            ]);
            return null;
        }

        $this->entityManager->persist($task);
        $this->entityManager->flush();

        // Update order statuses for all affected orders
        $this->updateOrderStatusesForTask($task);

        $this->logger->info('Task created successfully', [
            'task_id' => $task->getUuid(),
            'user_id' => $user->getUuid(),
            'grid_id' => $grid->getUuid(),
            'order_positions_count' => count($orderPositions)
        ]);

        return $task;
    }

    /**
     * Updates order statuses based on task assignments
     */
    public function updateOrderStatus(Order $order): void
    {
        $orderPositions = $order->getOrderPositions();
        $totalPositions = $orderPositions->count();
        $positionsWithTask = $orderPositions->filter(function (OrderPosition $position) {
            return $position->getTaskId() !== null;
        })->count();

        if ($positionsWithTask === 0) {
            $order->setStatus(OrderStatuses::ToProcess);
        } elseif ($positionsWithTask < $totalPositions) {
            $order->setStatus(OrderStatuses::PartiallyProcessed);
        } else {
            $order->setStatus(OrderStatuses::Processed);
        }

        $this->entityManager->persist($order);
        $this->entityManager->flush();
    }

    /**
     * Updates order statuses for all orders affected by a task
     */
    public function updateOrderStatusesForTask(Task $task): void
    {
        $affectedOrders = [];

        foreach ($task->getOrderPositions() as $orderPosition) {
            $order = $orderPosition->getOrderId();
            if ($order && !in_array($order, $affectedOrders, true)) {
                $affectedOrders[] = $order;
            }
        }

        foreach ($affectedOrders as $order) {
            $this->updateOrderStatus($order);
        }
    }

    /**
     * Removes all order positions from a task and updates order statuses
     */
    public function removeAllOrderPositionsFromTask(Task $task): void
    {
        $orderPositions = clone $task->getOrderPositions();
        $task->removeAllOrderPositions();

        // Update order statuses after removing the task's order positions
        foreach ($orderPositions as $orderPosition) {
            $order = $orderPosition->getOrderId();
            if ($order) {
                $this->updateOrderStatus($order);
            }
        }

        $this->entityManager->persist($task);
        $this->entityManager->flush();
    }
}
