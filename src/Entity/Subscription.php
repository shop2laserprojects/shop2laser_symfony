<?php

namespace App\Entity;

use App\Config\SubscriptionPlans;
use App\Config\SubscriptionStatuses;
use App\Repository\SubscriptionRepository;
use DateTime;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SubscriptionRepository::class)]
class Subscription
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\OneToOne(inversedBy: 'subscription', cascade: ['persist', 'remove'])]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false, onDelete: "CASCADE")]
    private ?User $user = null;

    #[ORM\Column(type: 'string', enumType: SubscriptionPlans::class)]
    private ?SubscriptionPlans $plan = null;

    #[ORM\Column(type: 'string', enumType: SubscriptionStatuses::class)]
    private ?SubscriptionStatuses $status = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeCustomerId = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeSubscriptionId = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $currentPeriodStart = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $currentPeriodEnd = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $updatedAt = null;

    #[ORM\Column(nullable: true)]
    private ?bool $cancelAtPeriodEnd = null;

    public function __construct()
    {
        $this->createdAt = new DateTime();
        $this->updatedAt = new DateTime();
        $this->cancelAtPeriodEnd = false;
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

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getPlan(): ?SubscriptionPlans
    {
        return $this->plan;
    }

    public function setPlan(SubscriptionPlans $plan): static
    {
        $this->plan = $plan;

        return $this;
    }

    public function getStatus(): ?SubscriptionStatuses
    {
        return $this->status;
    }

    public function setStatus(SubscriptionStatuses $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getStripeCustomerId(): ?string
    {
        return $this->stripeCustomerId;
    }

    public function setStripeCustomerId(?string $stripeCustomerId): static
    {
        $this->stripeCustomerId = $stripeCustomerId;

        return $this;
    }

    public function getStripeSubscriptionId(): ?string
    {
        return $this->stripeSubscriptionId;
    }

    public function setStripeSubscriptionId(?string $stripeSubscriptionId): static
    {
        $this->stripeSubscriptionId = $stripeSubscriptionId;

        return $this;
    }

    public function getCurrentPeriodStart(): ?DateTimeInterface
    {
        return $this->currentPeriodStart;
    }

    public function setCurrentPeriodStart(DateTimeInterface $currentPeriodStart): static
    {
        $this->currentPeriodStart = $currentPeriodStart;

        return $this;
    }

    public function getCurrentPeriodEnd(): ?DateTimeInterface
    {
        return $this->currentPeriodEnd;
    }

    public function setCurrentPeriodEnd(DateTimeInterface $currentPeriodEnd): static
    {
        $this->currentPeriodEnd = $currentPeriodEnd;

        return $this;
    }

    public function getCreatedAt(): ?DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function isCancelAtPeriodEnd(): ?bool
    {
        return $this->cancelAtPeriodEnd;
    }

    public function setCancelAtPeriodEnd(?bool $cancelAtPeriodEnd): static
    {
        $this->cancelAtPeriodEnd = $cancelAtPeriodEnd;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatuses::Active || $this->status === SubscriptionStatuses::Trial;
    }

    public function isTrial(): bool
    {
        return $this->status === SubscriptionStatuses::Trial;
    }

    public function hasUnlimitedEngravings(): bool
    {
        return $this->plan && $this->plan->hasUnlimitedEngravings();
    }

    public function getRemainingTrialDays(): int
    {
        if (!$this->isTrial()) {
            return 0;
        }

        $now = new DateTime();
        $trialEnd = $this->getCurrentPeriodEnd();

        if (!$trialEnd || $now >= $trialEnd) {
            return 0;
        }

        $interval = $now->diff($trialEnd);
        return $interval->days;
    }

    public function getTrialDaysTotal(): int
    {
        if (!$this->isTrial()) {
            return 0;
        }

        $trialStart = $this->getCurrentPeriodStart();
        $trialEnd = $this->getCurrentPeriodEnd();

        if (!$trialStart || !$trialEnd) {
            return 30; // Default trial period
        }

        $interval = $trialStart->diff($trialEnd);
        return $interval->days;
    }

    public function getUsedTrialDays(): int
    {
        return $this->getTrialDaysTotal() - $this->getRemainingTrialDays();
    }

    #[ORM\PreUpdate]
    public function preUpdate(): void
    {
        $this->updatedAt = new DateTime();
    }
}
