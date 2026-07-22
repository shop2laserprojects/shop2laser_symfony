<?php

namespace App\Entity;

use App\Config\OrderStatuses;
use App\Repository\OrderRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: '`order`')]
#[ORM\HasLifecycleCallbacks]
class Order
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne(inversedBy: 'orders')]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false, onDelete: "CASCADE")]
    private ?User $User = null;

    #[ORM\Column(enumType: OrderStatuses::class)]
    private ?OrderStatuses $status = null;

    #[ORM\Column(length: 255)]
    private ?string $channel = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $channelName = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $importer = null;

    #[ORM\Column(length: 255)]
    private ?string $order_id = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $externalReference = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $firstname = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastname = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $mtime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $ctime = null;

    /**
     * @var Collection<int, OrderPosition>
     */
    #[ORM\OneToMany(targetEntity: OrderPosition::class, mappedBy: 'order_id', orphanRemoval: true, cascade: ["persist"])]
    private Collection $orderPositions;

    public function __construct()
    {
        $this->orderPositions = new ArrayCollection();
    }

    public function getUser(): ?User
    {
        return $this->User;
    }

    public function setUser(?User $User): static
    {
        $this->User = $User;

        return $this;
    }

    public function getStatus(): ?OrderStatuses
    {
        return $this->status;
    }

    public function setStatus(OrderStatuses $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getChannel(): ?string
    {
        return $this->channel;
    }

    public function setChannel(string $channel): static
    {
        $this->channel = $channel;

        return $this;
    }

    public function getChannelName(): ?string
    {
        return $this->channelName;
    }

    public function setChannelName(?string $channelName): static
    {
        $this->channelName = $channelName;

        return $this;
    }

    public function getImporter(): ?string
    {
        return $this->importer;
    }

    public function setImporter(?string $importer): static
    {
        $this->importer = $importer;

        return $this;
    }

    public function getOrderId(): ?string
    {
        return $this->order_id;
    }

    public function setOrderId(string $order_id): static
    {
        $this->order_id = $order_id;

        return $this;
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

    public function getExternalReference(): ?string
    {
        return $this->externalReference;
    }

    public function setExternalReference(?string $externalReference): static
    {
        $this->externalReference = $externalReference;

        return $this;
    }

    public function getFirstname(): ?string
    {
        return $this->firstname;
    }

    public function setFirstname(?string $firstname): static
    {
        $this->firstname = $firstname;

        return $this;
    }

    public function getLastname(): ?string
    {
        return $this->lastname;
    }

    public function setLastname(?string $lastname): static
    {
        $this->lastname = $lastname;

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
            $orderPosition->setOrderId($this);
        }

        return $this;
    }

    public function removeOrderPosition(OrderPosition $orderPosition): static
    {
        if ($this->orderPositions->removeElement($orderPosition)) {
            // set the owning side to null (unless already changed)
            if ($orderPosition->getOrderId() === $this) {
                $orderPosition->setOrderId(null);
            }
        }

        return $this;
    }
}
