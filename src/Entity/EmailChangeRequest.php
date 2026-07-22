<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use DateTimeInterface;
use DateTime;

#[ORM\Entity]
#[ORM\Table(name: 'email_change_request')]
class EmailChangeRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_uuid', referencedColumnName: 'uuid', nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 255)]
    private ?string $oldEmail = null;

    #[ORM\Column(length: 255)]
    private ?string $newEmail = null;

    #[ORM\Column(length: 64)]
    private ?string $token = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $expiresAt = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $oldEmailConfirmed = false;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $newEmailConfirmed = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTime();
        $this->expiresAt = new DateTime('+24 hours');
        $this->token = bin2hex(random_bytes(32));
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getOldEmail(): ?string
    {
        return $this->oldEmail;
    }

    public function setOldEmail(string $oldEmail): static
    {
        $this->oldEmail = $oldEmail;
        return $this;
    }

    public function getNewEmail(): ?string
    {
        return $this->newEmail;
    }

    public function setNewEmail(string $newEmail): static
    {
        $this->newEmail = $newEmail;
        return $this;
    }

    public function getToken(): ?string
    {
        return $this->token;
    }

    public function setToken(string $token): static
    {
        $this->token = $token;
        return $this;
    }

    public function getExpiresAt(): ?DateTimeInterface
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(DateTimeInterface $expiresAt): static
    {
        $this->expiresAt = $expiresAt;
        return $this;
    }

    public function isOldEmailConfirmed(): bool
    {
        return $this->oldEmailConfirmed;
    }

    public function setOldEmailConfirmed(bool $oldEmailConfirmed): static
    {
        $this->oldEmailConfirmed = $oldEmailConfirmed;
        return $this;
    }

    public function isNewEmailConfirmed(): bool
    {
        return $this->newEmailConfirmed;
    }

    public function setNewEmailConfirmed(bool $newEmailConfirmed): static
    {
        $this->newEmailConfirmed = $newEmailConfirmed;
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

    public function isExpired(): bool
    {
        return new DateTime() > $this->expiresAt;
    }

    public function isBothEmailsConfirmed(): bool
    {
        return $this->oldEmailConfirmed && $this->newEmailConfirmed;
    }

    public function canBeCompleted(): bool
    {
        return $this->isBothEmailsConfirmed() && !$this->isExpired();
    }
}
