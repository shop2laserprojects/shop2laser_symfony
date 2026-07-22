<?php

namespace App\Entity;

use App\Repository\UsageEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UsageEventRepository::class)]
#[ORM\Table(name: 'usage_event')]
#[ORM\Index(columns: ['user_id', 'occurred_at'], name: 'idx_user_occurred')]
#[ORM\Index(columns: ['stripe_reported', 'occurred_at'], name: 'idx_stripe_pending')]
#[ORM\HasLifecycleCallbacks]
class UsageEvent
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'uuid', nullable: false)]
    private ?User $user = null;

    #[ORM\ManyToOne(targetEntity: Task::class)]
    #[ORM\JoinColumn(name: 'task_id', referencedColumnName: 'uuid', nullable: false)]
    private ?Task $task = null;

    #[ORM\Column(type: Types::INTEGER)]
    private ?int $engravingsCount = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $occurredAt = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $stripeReported = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $stripeReportedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    public function getUuid(): ?string
    {
        return $this->uuid;
    }

    public function setUuid(?string $uuid): static
    {
        $this->uuid = $uuid;
        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;
        return $this;
    }

    public function getTask(): ?Task
    {
        return $this->task;
    }

    public function setTask(?Task $task): static
    {
        $this->task = $task;
        return $this;
    }

    public function getEngravingsCount(): ?int
    {
        return $this->engravingsCount;
    }

    public function setEngravingsCount(int $engravingsCount): static
    {
        $this->engravingsCount = $engravingsCount;
        return $this;
    }

    public function getOccurredAt(): ?\DateTimeInterface
    {
        return $this->occurredAt;
    }

    public function setOccurredAt(\DateTimeInterface $occurredAt): static
    {
        $this->occurredAt = $occurredAt;
        return $this;
    }

    public function isStripeReported(): bool
    {
        return $this->stripeReported;
    }

    public function setStripeReported(bool $stripeReported): static
    {
        $this->stripeReported = $stripeReported;
        return $this;
    }

    public function getStripeReportedAt(): ?\DateTimeInterface
    {
        return $this->stripeReportedAt;
    }

    public function setStripeReportedAt(?\DateTimeInterface $stripeReportedAt): static
    {
        $this->stripeReportedAt = $stripeReportedAt;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function markAsReported(): static
    {
        $this->stripeReported = true;
        $this->stripeReportedAt = new \DateTime();
        return $this;
    }

    #[ORM\PrePersist]
    public function setTimestampsOnCreate(): void
    {
        $this->createdAt = new \DateTime();
    }
}
