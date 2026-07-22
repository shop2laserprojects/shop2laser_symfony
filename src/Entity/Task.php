<?php

namespace App\Entity;

use App\Config\TaskStatuses;
use App\Repository\TaskRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TaskRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Task
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false, onDelete: "CASCADE")]
    private ?User $user_id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: "grid_id", referencedColumnName: "uuid", nullable: false, onDelete: "CASCADE")]
    private ?Grid $grid_id = null;

    #[ORM\Column(enumType: TaskStatuses::class)]
    private ?TaskStatuses $status = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $mtime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $ctime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?DateTimeInterface $processedAt = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $taskNumber = null;

    /**
     * @var Collection<int, OrderPosition>
     */
    #[ORM\OneToMany(targetEntity: OrderPosition::class, mappedBy: 'task_id')]
    private Collection $orderPositions;

    public function __construct()
    {
        $this->orderPositions = new ArrayCollection();
    }

    public function getUuid(): ?string
    {
        return $this->uuid;
    }

    public function setUuid(?string $uuid): static
    {
        $this->uuid = $uuid;

        return $this;
    }

    public function getUserId(): ?User
    {
        return $this->user_id;
    }

    public function setUserId(?User $user_id): static
    {
        $this->user_id = $user_id;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->getUserId();
    }

    public function setUser(?User $user): static
    {
        return $this->setUserId($user);
    }

    public function getGridId(): ?Grid
    {
        return $this->grid_id;
    }

    public function setGridId(?Grid $grid_id): static
    {
        $this->grid_id = $grid_id;

        return $this;
    }

    public function getStatus(): ?TaskStatuses
    {
        return $this->status;
    }

    public function setStatus(TaskStatuses $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getMtime(): ?DateTimeInterface
    {
        return $this->mtime;
    }

    public function setMtime(DateTimeInterface $mtime): static
    {
        $this->mtime = $mtime;

        return $this;
    }

    public function getCtime(): ?DateTimeInterface
    {
        return $this->ctime;
    }

    public function setCtime(DateTimeInterface $ctime): static
    {
        $this->ctime = $ctime;

        return $this;
    }

    public function getProcessedAt(): ?DateTimeInterface
    {
        return $this->processedAt;
    }

    public function setProcessedAt(?DateTimeInterface $processedAt): static
    {
        $this->processedAt = $processedAt;

        return $this;
    }

    public function getTaskNumber(): ?int
    {
        return $this->taskNumber;
    }

    public function setTaskNumber(?int $taskNumber): static
    {
        $this->taskNumber = $taskNumber;

        return $this;
    }

    /**
     * @return Collection<int, OrderPosition>
     */
    public function getOrderPositions(): Collection
    {
        return $this->orderPositions;
    }

    public function addOrderPosition(OrderPosition $orderPosition): static
    {
        if (!$this->orderPositions->contains($orderPosition)) {
            $this->orderPositions->add($orderPosition);
            $orderPosition->setTaskId($this);
        }

        return $this;
    }

    public function removeOrderPosition(OrderPosition $orderPosition): static
    {
        if ($this->orderPositions->removeElement($orderPosition)) {
            // set the owning side to null (unless already changed)
            if ($orderPosition->getTaskId() === $this) {
                $orderPosition->setTaskId(null);
            }
        }

        return $this;
    }

    public function removeAllOrderPositions(): void
    {
        foreach ($this->orderPositions as $orderPosition) {
            $this->removeOrderPosition($orderPosition);
        }
    }

    #[ORM\PrePersist]
    public function setTimestampsOnCreate(): void
    {
        $this->ctime = new DateTimeImmutable();
        $this->mtime = new DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function setTimestampOnUpdate(): void
    {
        $this->mtime = new DateTimeImmutable();

        // Set processedAt when status changes to Processed
        if ($this->status === TaskStatuses::Processed && $this->processedAt === null) {
            $this->processedAt = new DateTimeImmutable();
        }
    }
}
