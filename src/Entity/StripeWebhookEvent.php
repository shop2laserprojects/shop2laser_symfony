<?php

namespace App\Entity;

use App\Repository\StripeWebhookEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: StripeWebhookEventRepository::class)]
#[ORM\Table(name: 'stripe_webhook_events')]
#[ORM\Index(columns: ['processed_at'], name: 'idx_processed_at')]
class StripeWebhookEvent
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 255)]
    private ?string $eventId = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $processedAt = null;

    public function getEventId(): ?string
    {
        return $this->eventId;
    }

    public function setEventId(string $eventId): static
    {
        $this->eventId = $eventId;
        return $this;
    }

    public function getProcessedAt(): ?\DateTimeInterface
    {
        return $this->processedAt;
    }

    public function setProcessedAt(\DateTimeInterface $processedAt): static
    {
        $this->processedAt = $processedAt;
        return $this;
    }
}
