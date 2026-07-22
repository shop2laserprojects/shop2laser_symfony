<?php

namespace App\Entity;

use App\Config\DeviceType;
use App\Config\OriginPoint;
use App\Config\SvgMode;
use App\Repository\LaserRepository;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: LaserRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Laser
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\ManyToOne(inversedBy: 'lasers')]
    #[ORM\JoinColumn(name: "user_id", referencedColumnName: "uuid", nullable: false, onDelete: "CASCADE")]
    private ?User $user_id = null;

    #[ORM\Column(type: 'string', enumType: DeviceType::class, length: 20, options: ['default' => 'laser'])]
    private DeviceType $type = DeviceType::LASER;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column]
    private ?float $workSurfaceWidth = null;

    #[ORM\Column]
    private ?float $workSurfaceHeight = null;

    #[ORM\Column(length: 255)]
    private ?string $exportFolder = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $manufacturer = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $model = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isManualDimensions = false;

    #[ORM\Column(type: 'string', enumType: SvgMode::class, options: ['default' => 'dpi_72'])]
    private SvgMode $svgMode = SvgMode::DPI_72;

    #[ORM\Column(type: 'string', enumType: OriginPoint::class, length: 20, options: ['default' => 'top_left'])]
    private OriginPoint $originPoint = OriginPoint::TOP_LEFT;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $firmwareVersion = null;

    #[ORM\Column(length: 45, nullable: true)]
    #[Assert\Regex(
        pattern: '/^(([0-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-5])\.){3}([0-9]|[1-9][0-9]|1[0-9]{2}|2[0-4][0-9]|25[0-5])$|^(([a-fA-F0-9]{1,4}:){7}[a-fA-F0-9]{1,4}|([a-fA-F0-9]{1,4}:){1,7}:|([a-fA-F0-9]{1,4}:){1,6}:[a-fA-F0-9]{1,4}|([a-fA-F0-9]{1,4}:){1,5}(:[a-fA-F0-9]{1,4}){1,2}|([a-fA-F0-9]{1,4}:){1,4}(:[a-fA-F0-9]{1,4}){1,3}|([a-fA-F0-9]{1,4}:){1,3}(:[a-fA-F0-9]{1,4}){1,4}|([a-fA-F0-9]{1,4}:){1,2}(:[a-fA-F0-9]{1,4}){1,5}|[a-fA-F0-9]{1,4}:((:[a-fA-F0-9]{1,4}){1,6})|:((:[a-fA-F0-9]{1,4}){1,7}|:))$/',
        message: 'laser.validation.invalid_ip_address'
    )]
    private ?string $ipAddress = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $mtime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $ctime = null;

    /**
     * @var Collection<int, Grid>
     */
    #[ORM\OneToMany(mappedBy: 'laser_id', targetEntity: Grid::class)]
    private Collection $grids;

    public function __construct()
    {
        $this->grids = new ArrayCollection();
        $this->exportFolder = $this->getDefaultExportFolder();
    }

    private function getDefaultExportFolder(): string
    {
        // Default-Wert für den Export-Ordner
        // Verwende den Namen, falls er bereits gesetzt ist, sonst einen Platzhalter
        $name = $this->name ?? 'laser';
        // Escape für WebDAV/FTP
        return preg_replace('/[^a-zA-Z0-9_-]/', '_', $name);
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

    public function getType(): DeviceType
    {
        return $this->type;
    }

    public function setType(DeviceType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        // Aktualisiere den Export-Ordner, wenn er noch nicht manuell gesetzt wurde
        if ($this->exportFolder === null || $this->exportFolder === $this->getDefaultExportFolder()) {
            $this->exportFolder = preg_replace('/[^a-zA-Z0-9_-]/', '_', $name);
        }

        return $this;
    }

    public function getExportFolder(): ?string
    {
        return $this->exportFolder;
    }

    public function setExportFolder(string $exportFolder): static
    {
        $this->exportFolder = $exportFolder;

        return $this;
    }

    public function getWorkSurfaceWidth(): ?float
    {
        return $this->workSurfaceWidth;
    }

    public function setWorkSurfaceWidth(float $workSurfaceWidth): static
    {
        $this->workSurfaceWidth = $workSurfaceWidth;

        return $this;
    }

    public function getWorkSurfaceHeight(): ?float
    {
        return $this->workSurfaceHeight;
    }

    public function setWorkSurfaceHeight(float $workSurfaceHeight): static
    {
        $this->workSurfaceHeight = $workSurfaceHeight;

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
            $grid->setLaserId($this);
        }

        return $this;
    }

    public function removeGrid(Grid $grid): static
    {
        if ($this->grids->removeElement($grid)) {
            // set the owning side to null (unless already changed)
            if ($grid->getLaserId() === $this) {
                $grid->setLaserId(null);
            }
        }

        return $this;
    }

    #[ORM\PrePersist]
    public function setTimestampsOnCreate(): void
    {
        if ($this->uuid === null) {
            $this->uuid = Uuid::v4()->toRfc4122();
        }
        $this->ctime = new DateTimeImmutable();
        $this->mtime = new DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function setTimestampOnUpdate(): void
    {
        $this->mtime = new DateTimeImmutable();
    }

    public function getManufacturer(): ?string
    {
        return $this->manufacturer;
    }

    public function setManufacturer(?string $manufacturer): static
    {
        $this->manufacturer = $manufacturer;

        return $this;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(?string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function isManualDimensions(): bool
    {
        return $this->isManualDimensions;
    }

    public function setIsManualDimensions(bool $isManualDimensions): static
    {
        $this->isManualDimensions = $isManualDimensions;

        return $this;
    }

    public function getSvgMode(): SvgMode
    {
        return $this->svgMode;
    }

    public function setSvgMode(SvgMode $svgMode): static
    {
        $this->svgMode = $svgMode;

        return $this;
    }

    public function getFirmwareVersion(): ?string
    {
        return $this->firmwareVersion;
    }

    public function setFirmwareVersion(?string $firmwareVersion): static
    {
        $this->firmwareVersion = $firmwareVersion;

        return $this;
    }

    public function getOriginPoint(): OriginPoint
    {
        return $this->originPoint;
    }

    public function setOriginPoint(OriginPoint $originPoint): static
    {
        $this->originPoint = $originPoint;

        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): static
    {
        $this->ipAddress = $ipAddress;

        return $this;
    }
}
