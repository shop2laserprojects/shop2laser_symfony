<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class PasskeyCredential extends AuthenticationMethod
{
    #[ORM\Column(length: 255)]
    private ?string $credentialId = null;

    #[ORM\Column(type: 'text')]
    private ?string $publicKey = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $userHandle = null;

    #[ORM\Column]
    private ?int $signCount = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $aaguid = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $deviceName = null;

    public function getType(): string
    {
        return 'passkey';
    }

    public function getCredentialId(): ?string
    {
        return $this->credentialId;
    }

    public function setCredentialId(string $credentialId): static
    {
        $this->credentialId = $credentialId;
        return $this;
    }

    public function getPublicKey(): ?string
    {
        return $this->publicKey;
    }

    public function setPublicKey(string $publicKey): static
    {
        $this->publicKey = $publicKey;
        return $this;
    }

    public function getUserHandle(): ?string
    {
        return $this->userHandle;
    }

    public function setUserHandle(?string $userHandle): static
    {
        $this->userHandle = $userHandle;
        return $this;
    }

    public function getSignCount(): ?int
    {
        return $this->signCount;
    }

    public function setSignCount(int $signCount): static
    {
        $this->signCount = $signCount;
        return $this;
    }

    public function getAaguid(): ?string
    {
        return $this->aaguid;
    }

    public function setAaguid(?string $aaguid): static
    {
        $this->aaguid = $aaguid;
        return $this;
    }

    public function getDeviceName(): ?string
    {
        return $this->deviceName;
    }

    public function setDeviceName(?string $deviceName): static
    {
        $this->deviceName = $deviceName;
        return $this;
    }
}
