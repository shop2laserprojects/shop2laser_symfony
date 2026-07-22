<?php

namespace App\Entity;

use App\Repository\FileTransferCredentialRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FileTransferCredentialRepository::class)]
#[ORM\HasLifecycleCallbacks]
class FileTransferCredential
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne(inversedBy: 'fileTransferCredentials')]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false)]
    private ?User $user = null;

    #[ORM\Column(length: 50)]
    private ?string $type = null; // 'ftps' oder 'webdav'

    #[ORM\Column]
    private ?bool $isActive = false;

    #[ORM\Column(length: 255)]
    private ?string $server = null; // FTPS-Server oder WebDAV-URL

    #[ORM\Column(length: 255)]
    private ?string $username = null;

    #[ORM\Column(length: 1000)]
    private ?string $encryptedPassword = null;

    #[ORM\Column(length: 255)]
    private ?string $basePath = null;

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

    public function getBasePath(): ?string
    {
        return $this->basePath;
    }

    public function setBasePath(string $basePath): static
    {
        $this->basePath = $basePath;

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
