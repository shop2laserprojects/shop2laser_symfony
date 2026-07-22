<?php

namespace App\Entity;

use App\Config\GridOrientations;
use App\Repository\GridRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: GridRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Grid
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne(inversedBy: 'grids')]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false, onDelete: "CASCADE")]
    private ?User $user_id = null;

    #[ORM\ManyToOne(inversedBy: 'grids')]
    #[ORM\JoinColumn(name: "laser_id", referencedColumnName: "uuid")]
    private ?Laser $laser_id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column]
    private ?float $work_surface_width = null;

    #[ORM\Column]
    private ?float $work_surface_height = null;

    #[ORM\Column(nullable: true)]
    private ?float $start_margin_top = null;

    #[ORM\Column(nullable: true)]
    private ?float $start_margin_left = null;

    #[ORM\Column]
    private ?int $columns_max = null;

    #[ORM\Column]
    private ?int $rows_max = null;

    #[ORM\Column(nullable: true)]
    private ?float $column_margin = null;

    #[ORM\Column(nullable: true)]
    private ?float $row_margin = null;

    #[ORM\Column(enumType: GridOrientations::class)]
    private ?GridOrientations $product_orientation = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $mtime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $ctime = null;

    /**
     * @var Collection<int, Product>
     */
    #[ORM\ManyToMany(targetEntity: Product::class, inversedBy: 'grids')]
    #[ORM\JoinTable(name: "grid_product")]
    #[ORM\JoinColumn(name: "grid_id", referencedColumnName: "uuid")]
    #[ORM\InverseJoinColumn(name: "product_id", referencedColumnName: "uuid")]
    private Collection $product_id;

    public function __construct()
    {
        $this->product_id = new ArrayCollection();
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

    public function getWorkSurfaceWidth(): ?float
    {
        return $this->work_surface_width;
    }

    public function setWorkSurfaceWidth(float $work_surface_width): static
    {
        $this->work_surface_width = $work_surface_width;

        return $this;
    }

    public function getWorkSurfaceHeight(): ?float
    {
        return $this->work_surface_height;
    }

    public function setWorkSurfaceHeight(float $work_surface_height): static
    {
        $this->work_surface_height = $work_surface_height;

        return $this;
    }

    public function getStartMarginTop(): ?float
    {
        return $this->start_margin_top;
    }

    public function setStartMarginTop(?float $start_margin_top): static
    {
        $this->start_margin_top = $start_margin_top;

        return $this;
    }

    public function getStartMarginLeft(): ?float
    {
        return $this->start_margin_left;
    }

    public function setStartMarginLeft(?float $start_margin_left): static
    {
        $this->start_margin_left = $start_margin_left;

        return $this;
    }

    public function getColumnsMax(): ?int
    {
        return $this->columns_max;
    }

    public function setColumnsMax(int $columns_max): static
    {
        $this->columns_max = $columns_max;

        return $this;
    }

    public function getRowsMax(): ?int
    {
        return $this->rows_max;
    }

    public function setRowsMax(int $rows_max): static
    {
        $this->rows_max = $rows_max;

        return $this;
    }

    public function getColumnMargin(): ?float
    {
        return $this->column_margin;
    }

    public function setColumnMargin(?float $column_margin): static
    {
        $this->column_margin = $column_margin;

        return $this;
    }

    public function getRowMargin(): ?float
    {
        return $this->row_margin;
    }

    public function setRowMargin(?float $row_margin): static
    {
        $this->row_margin = $row_margin;

        return $this;
    }

    public function getProductOrientation(): ?GridOrientations
    {
        return $this->product_orientation;
    }

    public function setProductOrientation(GridOrientations $product_orientation): static
    {
        $this->product_orientation = $product_orientation;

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
     * @return Collection<int, Product>
     */
    public function getProductId(): Collection
    {
        return $this->product_id;
    }

    public function addProductId(Product $productId): static
    {
        if (!$this->product_id->contains($productId)) {
            $this->product_id->add($productId);
        }

        return $this;
    }

    public function removeProductId(Product $productId): static
    {
        $this->product_id->removeElement($productId);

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

    public function getLaserId(): ?Laser
    {
        return $this->laser_id;
    }

    public function setLaserId(?Laser $laser_id): static
    {
        $this->laser_id = $laser_id;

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

}
