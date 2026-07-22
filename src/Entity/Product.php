<?php

namespace App\Entity;

use App\Repository\ProductRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

enum ProductType: string
{
    case INTERNAL = 'internal';
    case EXTERNAL = 'external';
}

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Product
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne(inversedBy: 'products')]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false, onDelete: "CASCADE")]
    private ?User $user_id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column]
    private ?float $width = null;

    #[ORM\Column]
    private ?float $height = null;

    #[ORM\Column(type: Types::JSON)]
    private ?array $elements = [];

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $mtime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $ctime = null;

    #[ORM\Column(length: 255, enumType: ProductType::class, nullable: false)]
    private ProductType $product_type = ProductType::INTERNAL;


    #[ORM\Column(length: 255, nullable: true)]
    private ?string $sku = null;

    #[ORM\Column]
    private int $sides = 1;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    /**
     * @var Collection<int, Grid>
     */
    #[ORM\ManyToMany(targetEntity: Grid::class, mappedBy: 'product_id')]
    private Collection $grids;

    /**
     * @var Collection<int, ProductChannel>
     */
    #[ORM\OneToMany(targetEntity: ProductChannel::class, mappedBy: 'product', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $productChannels;

    public function __construct()
    {
        $this->grids = new ArrayCollection();
        $this->productChannels = new ArrayCollection();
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

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getWidth(): ?float
    {
        return $this->width;
    }

    public function setWidth(float $width): static
    {
        $this->width = $width;

        return $this;
    }

    public function getHeight(): ?float
    {
        return $this->height;
    }

    public function setHeight(float $height): static
    {
        $this->height = $height;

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

    /**
     * @return Collection<int, Grid>
     */
    public function getGrids(): Collection
    {
        return $this->grids;
    }

    public function addGrid(Grid $grid): static
    {
        if (!$this->grids->contains($grid)) {
            $this->grids->add($grid);
            $grid->addProductId($this);
        }

        return $this;
    }

    public function removeGrid(Grid $grid): static
    {
        if (!$this->grids->contains($grid)) {
            return $this;
        }

        $this->grids->removeElement($grid);
        $grid->removeProductId($this);

        return $this;
    }

    public function getElements(): ?array
    {
        return $this->elements;
    }

    public function setElements(?array $elements): static
    {
        $processedElements = [];
        foreach ($elements as $element) {
            if (!empty($element['type']) && (!empty($element['color']) || in_array(
                        $element['type'],
                        ['amazon_svg', 'slot']
                    ))) {
                $processedElements[] = [
                    'id' => $element['id'] ?? uniqid('el_', true),
                    'type' => $element['type'],
                    'color' => $element['color'],
                    'width' => $element['width'] ?? null,
                    'height' => $element['height'] ?? null,
                    'top' => $element['top'] ?? 0,
                    'font_size' => $element['font_size'] ?? null,
                    'font' => $element['font'] ?? null,
                    'max_chars' => $element['max_chars'] ?? null,
                    'text' => $element['text'] ?? null,
                    'alignment' => $element['alignment'] ?? 'left',
                    'vertical_alignment' => $element['vertical_alignment'] ?? 'top',
                    'border_distance' => $element['border_distance'] ?? 0,
                    'side' => $element['side'] ?? 1,
                    'image_position' => $element['image_position'] ?? '',
                    'slot_name' => $element['slot_name'] ?? null,
                    'name' => $element['name'] ?? '',
                    'padding_percent' => $element['padding_percent'] ?? null,
                ];
            }
        }

        $this->elements = $processedElements;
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

    public function getProductType(): ProductType
    {
        return $this->product_type;
    }

    public function setProductType(ProductType $product_type): static
    {
        $this->product_type = $product_type;

        return $this;
    }


    public function getSku(): ?string
    {
        return $this->sku;
    }

    public function setSku(?string $sku): static
    {
        $this->sku = $sku;

        return $this;
    }

    public function getSides(): int
    {
        return $this->sides;
    }

    public function setSides(int $sides): static
    {
        $this->sides = $sides;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    /**
     * @return Collection<int, ProductChannel>
     */
    public function getProductChannels(): Collection
    {
        return $this->productChannels;
    }

    public function addProductChannel(ProductChannel $productChannel): static
    {
        if (!$this->productChannels->contains($productChannel)) {
            $this->productChannels->add($productChannel);
            $productChannel->setProduct($this);
        }

        return $this;
    }

    public function removeProductChannel(ProductChannel $productChannel): static
    {
        if ($this->productChannels->removeElement($productChannel)) {
            // set the owning side to null (unless already changed)
            if ($productChannel->getProduct() === $this) {
                $productChannel->setProduct(null);
            }
        }

        return $this;
    }

    /**
     * Get ProductChannel for a specific channel
     */
    public function getProductChannelForChannel(string $channel): ?ProductChannel
    {
        foreach ($this->productChannels as $productChannel) {
            if ($productChannel->getChannel() === $channel) {
                return $productChannel;
            }
        }
        return null;
    }

    /**
     * Get external ID for a specific channel
     */
    public function getExternalIdForChannel(string $channel): ?string
    {
        $productChannel = $this->getProductChannelForChannel($channel);
        return $productChannel ? $productChannel->getExternalId() : null;
    }

    /**
     * Get external article number for a specific channel
     */
    public function getExternalArticleNumberForChannel(string $channel): ?string
    {
        $productChannel = $this->getProductChannelForChannel($channel);
        return $productChannel ? $productChannel->getExternalArticleNumber() : null;
    }
}
