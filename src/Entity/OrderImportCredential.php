<?php

namespace App\Entity;

use App\Repository\OrderImportCredentialRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OrderImportCredentialRepository::class)]
#[ORM\HasLifecycleCallbacks]
class OrderImportCredential
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne(inversedBy: 'orderImportCredentials')]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null; // z.B. "Amazon Lieferant XY"

    #[ORM\Column(length: 50)]
    private ?string $type = null; // 'ftps', 'webdav'

    #[ORM\Column]
    private ?bool $isActive = false;

    #[ORM\Column(length: 255)]
    private ?string $server = null; // FTPS-Server, WebDAV-URL

    #[ORM\Column(length: 255)]
    private ?string $username = null;

    #[ORM\Column(length: 1000)]
    private ?string $encryptedPassword = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $importPath = null; // Pfad wo die ZIPs liegen (z.B. /incoming)

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $processedPath = null; // Pfad für verarbeitete ZIPs (z.B. /processed)

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $failedPath = null; // Pfad für fehlgeschlagene ZIPs (z.B. /failed)

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $config = []; // Zusätzliche Konfiguration

    #[ORM\Column(type: Types::JSON)]
    private array $notifyEmails = []; // Email-Adressen für Benachrichtigungen

    #[ORM\Column(type: Types::INTEGER)]
    private int $pollingInterval = 5; // Minuten

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?DateTimeInterface $lastImportAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $ctime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $mtime = null;

    /**
     * Transient property (not stored in database)
     */
    private ?string $plainPassword = null;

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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function isActive(): ?bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getServer(): ?string
    {
        return $this->server;
    }

    public function setServer(string $server): static
    {
        $this->server = $server;

        return $this;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->plainPassword;
    }

    public function setPassword(?string $password): static
    {
        $this->plainPassword = $password;

        return $this;
    }

    public function getEncryptedPassword(): ?string
    {
        return $this->encryptedPassword;
    }

    public function setEncryptedPassword(?string $encryptedPassword): static
    {
        $this->encryptedPassword = $encryptedPassword;

        return $this;
    }

    public function getImportPath(): ?string
    {
        return $this->importPath;
    }

    public function setImportPath(?string $importPath): static
    {
        $this->importPath = $importPath;

        return $this;
    }

    public function getProcessedPath(): ?string
    {
        return $this->processedPath;
    }

    public function setProcessedPath(?string $processedPath): static
    {
        $this->processedPath = $processedPath;

        return $this;
    }

    public function getFailedPath(): ?string
    {
        return $this->failedPath;
    }

    public function setFailedPath(?string $failedPath): static
    {
        $this->failedPath = $failedPath;

        return $this;
    }

    public function getConfig(): ?array
    {
        return $this->config;
    }

    public function setConfig(?array $config): static
    {
        $this->config = $config;

        return $this;
    }

    public function getNotifyEmails(): array
    {
        return $this->notifyEmails;
    }

    public function setNotifyEmails(array $notifyEmails): static
    {
        $this->notifyEmails = $notifyEmails;

        return $this;
    }

    public function getPollingInterval(): int
    {
        return $this->pollingInterval;
    }

    public function setPollingInterval(int $pollingInterval): static
    {
        $this->pollingInterval = $pollingInterval;

        return $this;
    }

    public function getLastImportAt(): ?DateTimeInterface
    {
        return $this->lastImportAt;
    }

    public function setLastImportAt(?DateTimeInterface $lastImportAt): static
    {
        $this->lastImportAt = $lastImportAt;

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

    public function getMtime(): ?DateTimeInterface
    {
        return $this->mtime;
    }

    public function setMtime(DateTimeInterface $mtime): static
    {
        $this->mtime = $mtime;

        return $this;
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
    }
}
