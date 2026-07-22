<?php

namespace App\Entity;

use App\Repository\UserRepository;
use DateTime;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Scheb\TwoFactorBundle\Model\BackupCodeInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface as TotpTwoFactorInterface;
use Scheb\TwoFactorBundle\Model\TrustedDeviceInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, TotpTwoFactorInterface, TrustedDeviceInterface, BackupCodeInterface
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private ?string $uuid = null;

    #[ORM\Column(length: 255, unique: true)]
    private ?string $emailAddress = null;

    #[ORM\Column(length: 20, unique: true, nullable: true)]
    private ?string $customerNumber = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $companyName = null;

    #[ORM\Column(length: 255)]
    private ?string $password = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $billingCountry = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $registrationCouponCode = null;

    #[ORM\Column(length: 2, nullable: true)]
    private ?string $locale = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $unitSystem = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isVerified = false;

    #[ORM\Column(type: 'boolean')]
    private bool $twoFactorEnabled = false;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $totpSecret = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $backupCodes = null;

    #[ORM\Column(type: 'string', length: 50, nullable: true)]
    private ?string $securityLevel = 'standard';

    #[ORM\Column(type: 'string', length: 2, nullable: true)]
    private ?string $lastLoginCountry = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $trustedCountries = null;

    #[ORM\Column]
    private ?int $failedLoginAttempts = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?DateTimeInterface $lastLoginTime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $mtime = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?DateTimeInterface $ctime = null;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(type: 'integer')]
    private int $trustedTokenVersion = 0;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $isDemoAccount = false;

    #[ORM\Column(type: 'integer', options: ['default' => 60])]
    private int $laserJobRetentionDays = 60;

    #[ORM\Column(type: 'integer', options: ['default' => 60])]
    private int $orderRetentionDays = 60;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $isDeactivated = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?DateTimeInterface $deactivatedAt = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $timezone = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $preferredPaperSize = null;

    #[ORM\Column(length: 1, nullable: true)]
    private ?string $preferredPaperOrientation = null;

    /**
     * @var Collection<int, Order>
     */
    #[ORM\OneToMany(targetEntity: Order::class, mappedBy: 'User', cascade: ['remove'], orphanRemoval: true)]
    private Collection $orders;

    /**
     * @var Collection<int, Product>
     */
    #[ORM\OneToMany(targetEntity: Product::class, mappedBy: 'user_id', cascade: ['remove'], orphanRemoval: true)]
    private Collection $products;

    /**
     * @var Collection<int, Grid>
     */
    #[ORM\OneToMany(targetEntity: Grid::class, mappedBy: 'user_id', cascade: ['remove'], orphanRemoval: true)]
    private Collection $grids;

    /**
     * @var Collection<int, Laser>
     */
    #[ORM\OneToMany(targetEntity: Laser::class, mappedBy: 'user_id', cascade: ['remove'], orphanRemoval: true)]
    private Collection $lasers;

    /**
     * @var Collection<int, Image>
     */
    #[ORM\OneToMany(targetEntity: Image::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $images;

    /**
     * @var Collection<int, Font>
     */
    #[ORM\OneToMany(targetEntity: Font::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $fonts;

    /**
     * @var Collection<int, Color>
     */
    #[ORM\OneToMany(targetEntity: Color::class, mappedBy: 'user')]
    private Collection $colors;

    #[ORM\OneToOne(mappedBy: 'user', targetEntity: Subscription::class, cascade: ['persist', 'remove'])]
    private ?Subscription $subscription = null;

    /**
     * @var Collection<int, ApiCredential>
     */
    #[ORM\OneToMany(targetEntity: ApiCredential::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $apiCredentials;

    /**
     * @var Collection<int, FileTransferCredential>
     */
    #[ORM\OneToMany(targetEntity: FileTransferCredential::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $fileTransferCredentials;

    /**
     * @var Collection<int, OrderImportCredential>
     */
    #[ORM\OneToMany(targetEntity: OrderImportCredential::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $orderImportCredentials;

    /**
     * @var Collection<int, AuthenticationMethod>
     */
    #[ORM\OneToMany(targetEntity: AuthenticationMethod::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $authenticationMethods;


    /**
     * @var Collection<int, WebauthnCredential>
     */
    #[ORM\OneToMany(targetEntity: WebauthnCredential::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $webauthnCredentials;

    /**
     * @var Collection<int, ProductImportJob>
     */
    #[ORM\OneToMany(targetEntity: ProductImportJob::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $productImportJobs;

    /**
     * @var Collection<int, OrderImportJob>
     */
    #[ORM\OneToMany(targetEntity: OrderImportJob::class, mappedBy: 'user', cascade: ['remove'], orphanRemoval: true)]
    private Collection $orderImportJobs;

    public function __construct()
    {
        $this->orders = new ArrayCollection();
        $this->products = new ArrayCollection();
        $this->grids = new ArrayCollection();
        $this->lasers = new ArrayCollection();
        $this->images = new ArrayCollection();
        $this->fonts = new ArrayCollection();
        $this->colors = new ArrayCollection();
        $this->apiCredentials = new ArrayCollection();
        $this->fileTransferCredentials = new ArrayCollection();
        $this->orderImportCredentials = new ArrayCollection();
        $this->authenticationMethods = new ArrayCollection();
        $this->webauthnCredentials = new ArrayCollection();
        $this->productImportJobs = new ArrayCollection();
        $this->orderImportJobs = new ArrayCollection();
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

    public function getEmailAddress(): ?string
    {
        return $this->emailAddress;
    }

    public function setEmailAddress(string $emailAddress): static
    {
        $this->emailAddress = $emailAddress;

        return $this;
    }

    public function getCustomerNumber(): ?string
    {
        return $this->customerNumber;
    }

    public function setCustomerNumber(?string $customerNumber): static
    {
        $this->customerNumber = $customerNumber;

        return $this;
    }

    public function getCompanyName(): ?string
    {
        return $this->companyName;
    }

    public function setCompanyName(?string $companyName): static
    {
        $this->companyName = $companyName;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getFailedLoginAttempts(): ?int
    {
        return $this->failedLoginAttempts;
    }

    public function setFailedLoginAttempts(int $failedLoginAttempts): static
    {
        $this->failedLoginAttempts = $failedLoginAttempts;

        return $this;
    }

    public function getLastLoginTime(): ?DateTimeInterface
    {
        return $this->lastLoginTime;
    }

    public function setLastLoginTime(?DateTimeInterface $lastLoginTime): static
    {
        $this->lastLoginTime = $lastLoginTime;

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

    public function getRoles(): array
    {
        $roles = $this->roles;
        // Guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string)$this->emailAddress;
    }

    public function getSalt(): ?string
    {
        // Not needed when using modern hashing algorithms (e.g., bcrypt, argon2i)
        return null;
    }

    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    /**
     * @return Collection<int, Order>
     */
    public function getOrders(): Collection
    {
        return $this->orders;
    }

    public function addOrder(Order $order): static
    {
        if (!$this->orders->contains($order)) {
            $this->orders->add($order);
            $order->setUser($this);
        }

        return $this;
    }

    public function removeOrder(Order $order): static
    {
        if ($this->orders->removeElement($order)) {
            // set the owning side to null (unless already changed)
            if ($order->getUser() === $this) {
                $order->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Product>
     */
    public function getProducts(): Collection
    {
        return $this->products;
    }

    public function addProduct(Product $product): static
    {
        if (!$this->products->contains($product)) {
            $this->products->add($product);
            $product->setUserId($this);
        }

        return $this;
    }

    public function removeProduct(Product $product): static
    {
        if ($this->products->removeElement($product)) {
            // set the owning side to null (unless already changed)
            if ($product->getUserId() === $this) {
                $product->setUserId(null);
            }
        }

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
            $grid->setUserId($this);
        }

        return $this;
    }

    public function removeGrid(Grid $grid): static
    {
        if ($this->grids->removeElement($grid)) {
            // set the owning side to null (unless already changed)
            if ($grid->getUserId() === $this) {
                $grid->setUserId(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Laser>
     */
    public function getLasers(): Collection
    {
        return $this->lasers;
    }

    public function addLaser(Laser $laser): static
    {
        if (!$this->lasers->contains($laser)) {
            $this->lasers->add($laser);
            $laser->setUserId($this);
        }

        return $this;
    }

    public function removeLaser(Laser $laser): static
    {
        if ($this->lasers->removeElement($laser)) {
            // set the owning side to null (unless already changed)
            if ($laser->getUserId() === $this) {
                $laser->setUserId(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Image>
     */
    public function getImages(): Collection
    {
        return $this->images;
    }

    public function addImage(Image $image): static
    {
        if (!$this->images->contains($image)) {
            $this->images->add($image);
            $image->setUser($this);
        }

        return $this;
    }

    public function removeImage(Image $image): static
    {
        if ($this->images->removeElement($image)) {
            // set the owning side to null (unless already changed)
            if ($image->getUser() === $this) {
                $image->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Font>
     */
    public function getFonts(): Collection
    {
        return $this->fonts;
    }

    public function addFont(Font $font): static
    {
        if (!$this->fonts->contains($font)) {
            $this->fonts->add($font);
            $font->setUser($this);
        }

        return $this;
    }

    public function removeFont(Font $font): static
    {
        if ($this->fonts->removeElement($font)) {
            // set the owning side to null (unless already changed)
            if ($font->getUser() === $this) {
                $font->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Color>
     */
    public function getColors(): Collection
    {
        return $this->colors;
    }

    public function addColor(Color $color): static
    {
        if (!$this->colors->contains($color)) {
            $this->colors->add($color);
            $color->setUser($this);
        }

        return $this;
    }

    public function removeColor(Color $color): static
    {
        if ($this->colors->removeElement($color)) {
            // set the owning side to null (unless already changed)
            if ($color->getUser() === $this) {
                $color->setUser(null);
            }
        }

        return $this;
    }

    public function getSubscription(): ?Subscription
    {
        return $this->subscription;
    }

    public function setSubscription(?Subscription $subscription): static
    {
        // unset the owning side of the relation if necessary
        if ($subscription === null && $this->subscription !== null) {
            $this->subscription->setUser(null);
        }

        // set the owning side of the relation if necessary
        if ($subscription !== null && $subscription->getUser() !== $this) {
            $subscription->setUser($this);
        }

        $this->subscription = $subscription;

        return $this;
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription !== null && $this->subscription->isActive();
    }

    /**
     * @return Collection<int, ApiCredential>
     */
    public function getApiCredentials(): Collection
    {
        return $this->apiCredentials;
    }

    public function addApiCredential(ApiCredential $apiCredential): static
    {
        if (!$this->apiCredentials->contains($apiCredential)) {
            $this->apiCredentials->add($apiCredential);
            $apiCredential->setUser($this);
        }

        return $this;
    }

    public function removeApiCredential(ApiCredential $apiCredential): static
    {
        if ($this->apiCredentials->removeElement($apiCredential)) {
            // set the owning side to null (unless already changed)
            if ($apiCredential->getUser() === $this) {
                $apiCredential->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, FileTransferCredential>
     */
    public function getFileTransferCredentials(): Collection
    {
        return $this->fileTransferCredentials;
    }

    public function addFileTransferCredential(FileTransferCredential $credential): static
    {
        if (!$this->fileTransferCredentials->contains($credential)) {
            $this->fileTransferCredentials->add($credential);
            $credential->setUser($this);
        }

        return $this;
    }

    public function removeFileTransferCredential(FileTransferCredential $credential): static
    {
        if ($this->fileTransferCredentials->removeElement($credential)) {
            // set the owning side to null (unless already changed)
            if ($credential->getUser() === $this) {
                $credential->setUser(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, OrderImportCredential>
     */
    public function getOrderImportCredentials(): Collection
    {
        return $this->orderImportCredentials;
    }

    public function addOrderImportCredential(OrderImportCredential $credential): static
    {
        if (!$this->orderImportCredentials->contains($credential)) {
            $this->orderImportCredentials->add($credential);
            $credential->setUser($this);
        }

        return $this;
    }

    public function removeOrderImportCredential(OrderImportCredential $credential): static
    {
        if ($this->orderImportCredentials->removeElement($credential)) {
            // set the owning side to null (unless already changed)
            if ($credential->getUser() === $this) {
                $credential->setUser(null);
            }
        }

        return $this;
    }

    public function getBillingCountry(): ?string
    {
        return $this->billingCountry;
    }

    public function setBillingCountry(?string $billingCountry): static
    {
        $this->billingCountry = $billingCountry;

        return $this;
    }

    public function getRegistrationCouponCode(): ?string
    {
        return $this->registrationCouponCode;
    }

    public function setRegistrationCouponCode(?string $registrationCouponCode): static
    {
        $this->registrationCouponCode = $registrationCouponCode;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    public function getUnitSystem(): ?string
    {
        return $this->unitSystem;
    }

    public function setUnitSystem(?string $unitSystem): static
    {
        $this->unitSystem = $unitSystem;

        return $this;
    }

    public function isMetricSystem(): bool
    {
        return $this->unitSystem === 'metric' || $this->unitSystem === null;
    }

    public function isImperialSystem(): bool
    {
        return $this->unitSystem === 'imperial';
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setIsVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    // 2FA Methods
    public function isTwoFactorEnabled(): bool
    {
        return $this->twoFactorEnabled;
    }

    public function setTwoFactorEnabled(bool $twoFactorEnabled): static
    {
        $this->twoFactorEnabled = $twoFactorEnabled;
        return $this;
    }

    // TOTP Methods
    public function isTotpAuthenticationEnabled(): bool
    {
        return $this->totpSecret !== null && $this->twoFactorEnabled;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->emailAddress;
    }

    public function getTotpAuthenticationAccountName(): string
    {
        return $this->emailAddress;
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        if (!$this->totpSecret) {
            return null;
        }

        return new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }

    public function getTotpSecret(): ?string
    {
        return $this->totpSecret;
    }

    public function setTotpSecret(?string $totpSecret): static
    {
        $this->totpSecret = $totpSecret;
        return $this;
    }

    // Backup Code Methods (BackupCodeInterface)
    public function isBackupCode(string $code): bool
    {
        if (!$this->backupCodes) {
            return false;
        }

        // Check against hashed backup codes
        foreach ($this->backupCodes as $hashedCode) {
            if (password_verify($code, $hashedCode)) {
                return true;
            }
        }

        return false;
    }

    public function invalidateBackupCode(string $code): void
    {
        if (!$this->backupCodes) {
            return;
        }

        // Find and remove the matching hashed code
        foreach ($this->backupCodes as $key => $hashedCode) {
            if (password_verify($code, $hashedCode)) {
                unset($this->backupCodes[$key]);
                $this->backupCodes = array_values($this->backupCodes);
                break;
            }
        }
    }

    public function getBackupCodes(): ?array
    {
        return $this->backupCodes;
    }

    public function setBackupCodes(?array $backupCodes): static
    {
        $this->backupCodes = $backupCodes;
        return $this;
    }

    // Security Level Methods
    public function getSecurityLevel(): ?string
    {
        return $this->securityLevel;
    }

    public function setSecurityLevel(?string $securityLevel): static
    {
        $this->securityLevel = $securityLevel;
        return $this;
    }

    // Geo-Fencing Methods
    public function getLastLoginCountry(): ?string
    {
        return $this->lastLoginCountry;
    }

    public function setLastLoginCountry(?string $lastLoginCountry): static
    {
        $this->lastLoginCountry = $lastLoginCountry;
        return $this;
    }

    public function getTrustedCountries(): ?array
    {
        return $this->trustedCountries;
    }

    public function setTrustedCountries(?array $trustedCountries): static
    {
        $this->trustedCountries = $trustedCountries;
        return $this;
    }

    public function isCountryTrusted(string $countryCode): bool
    {
        if (!$this->trustedCountries) {
            return false;
        }

        return in_array($countryCode, $this->trustedCountries, true);
    }

    public function addTrustedCountry(string $countryCode): static
    {
        if (!$this->trustedCountries) {
            $this->trustedCountries = [];
        }

        if (!in_array($countryCode, $this->trustedCountries, true)) {
            $this->trustedCountries[] = $countryCode;
        }

        return $this;
    }

    // Authentication Methods Collection

    /**
     * @return Collection<int, AuthenticationMethod>
     */
    public function getAuthenticationMethods(): Collection
    {
        return $this->authenticationMethods;
    }

    public function addAuthenticationMethod(AuthenticationMethod $authenticationMethod): static
    {
        if (!$this->authenticationMethods->contains($authenticationMethod)) {
            $this->authenticationMethods->add($authenticationMethod);
            $authenticationMethod->setUser($this);
        }

        return $this;
    }

    public function removeAuthenticationMethod(AuthenticationMethod $authenticationMethod): static
    {
        if ($this->authenticationMethods->removeElement($authenticationMethod)) {
            if ($authenticationMethod->getUser() === $this) {
                $authenticationMethod->setUser(null);
            }
        }

        return $this;
    }


    // WebAuthn Credentials Collection

    /**
     * @return Collection<int, WebauthnCredential>
     */
    public function getWebauthnCredentials(): Collection
    {
        return $this->webauthnCredentials;
    }

    public function addWebauthnCredential(WebauthnCredential $webauthnCredential): static
    {
        if (!$this->webauthnCredentials->contains($webauthnCredential)) {
            $this->webauthnCredentials->add($webauthnCredential);
            $webauthnCredential->setUser($this);
        }

        return $this;
    }

    public function removeWebauthnCredential(WebauthnCredential $webauthnCredential): static
    {
        if ($this->webauthnCredentials->removeElement($webauthnCredential)) {
            if ($webauthnCredential->getUser() === $this) {
                $webauthnCredential->setUser(null);
            }
        }

        return $this;
    }

    // Trusted Device Methods
    public function getTrustedTokenVersion(): int
    {
        return $this->trustedTokenVersion;
    }

    public function setTrustedTokenVersion(int $trustedTokenVersion): static
    {
        $this->trustedTokenVersion = $trustedTokenVersion;
        return $this;
    }

    // Product Import Jobs Collection

    /**
     * @return Collection<int, ProductImportJob>
     */
    public function getProductImportJobs(): Collection
    {
        return $this->productImportJobs;
    }

    public function addProductImportJob(ProductImportJob $productImportJob): static
    {
        if (!$this->productImportJobs->contains($productImportJob)) {
            $this->productImportJobs->add($productImportJob);
            $productImportJob->setUser($this);
        }

        return $this;
    }

    public function removeProductImportJob(ProductImportJob $productImportJob): static
    {
        if ($this->productImportJobs->removeElement($productImportJob)) {
            if ($productImportJob->getUser() === $this) {
                $productImportJob->setUser(null);
            }
        }

        return $this;
    }

    // Order Import Jobs Collection

    /**
     * @return Collection<int, OrderImportJob>
     */
    public function getOrderImportJobs(): Collection
    {
        return $this->orderImportJobs;
    }

    public function addOrderImportJob(OrderImportJob $orderImportJob): static
    {
        if (!$this->orderImportJobs->contains($orderImportJob)) {
            $this->orderImportJobs->add($orderImportJob);
            $orderImportJob->setUser($this);
        }

        return $this;
    }

    public function removeOrderImportJob(OrderImportJob $orderImportJob): static
    {
        if ($this->orderImportJobs->removeElement($orderImportJob)) {
            if ($orderImportJob->getUser() === $this) {
                $orderImportJob->setUser(null);
            }
        }

        return $this;
    }

    // Demo Account Methods
    public function isDemoAccount(): bool
    {
        return $this->isDemoAccount;
    }

    public function setIsDemoAccount(bool $isDemoAccount): static
    {
        $this->isDemoAccount = $isDemoAccount;
        return $this;
    }

    // Data Retention Methods
    public function getLaserJobRetentionDays(): int
    {
        return $this->laserJobRetentionDays;
    }

    public function setLaserJobRetentionDays(int $laserJobRetentionDays): static
    {
        $this->laserJobRetentionDays = max(60, $laserJobRetentionDays); // Minimum 60 days
        return $this;
    }

    public function getOrderRetentionDays(): int
    {
        return $this->orderRetentionDays;
    }

    public function setOrderRetentionDays(int $orderRetentionDays): static
    {
        $this->orderRetentionDays = max(60, $orderRetentionDays); // Minimum 60 days
        return $this;
    }

    // Address format helper methods
    public function requiresStateField(): bool
    {
        return in_array($this->billingCountry, ['US', 'CA'], true);
    }

    public function isUsAddressFormat(): bool
    {
        return in_array($this->billingCountry, ['US', 'CA'], true);
    }

    // Account Deactivation Methods
    public function isDeactivated(): bool
    {
        return $this->isDeactivated;
    }

    public function setIsDeactivated(bool $isDeactivated): static
    {
        $this->isDeactivated = $isDeactivated;

        if ($isDeactivated && $this->deactivatedAt === null) {
            $this->deactivatedAt = new DateTime();
        } elseif (!$isDeactivated) {
            $this->deactivatedAt = null;
        }

        return $this;
    }

    public function getDeactivatedAt(): ?DateTimeInterface
    {
        return $this->deactivatedAt;
    }

    public function setDeactivatedAt(?DateTimeInterface $deactivatedAt): static
    {
        $this->deactivatedAt = $deactivatedAt;
        return $this;
    }

    /**
     * Prüft ob der Account aktiv ist (nicht deaktiviert und nicht Demo-Account ohne Subscription)
     */
    public function isAccountActive(): bool
    {
        if ($this->isDeactivated) {
            return false;
        }

        // Demo-Accounts ohne aktive Subscription sind auch inaktiv
        if ($this->isDemoAccount && !$this->hasActiveSubscription()) {
            return false;
        }

        return true;
    }

    /**
     * Prüft ob der User bestimmte Features nutzen kann
     */
    public function canUseFeatures(): bool
    {
        return $this->isAccountActive() && $this->hasActiveSubscription();
    }

    // Timezone Methods
    public function getTimezone(): ?string
    {
        return $this->timezone;
    }

    public function setTimezone(?string $timezone): static
    {
        $this->timezone = $timezone;
        return $this;
    }

    /**
     * Gibt die effektive Zeitzone zurück - entweder die explizit gesetzte oder eine basierend auf dem Land
     * Wird verwendet in Stimulus
     */
    public function getEffectiveTimezone(): string
    {
        if ($this->timezone) {
            return $this->timezone;
        }

        // Fallback auf Country-basierte Zeitzone
        return $this->getTimezoneForCountry($this->billingCountry);
    }

    /**
     * Gibt die Zeitzone für ein Land zurück (Fallback-Funktion)
     */
    private function getTimezoneForCountry(?string $countryCode): string
    {
        if (!$countryCode) {
            return 'UTC';
        }

        $map = [
            // Africa
            'DZ' => 'Africa/Algiers',
            'AO' => 'Africa/Luanda',
            'EG' => 'Africa/Cairo',
            'ET' => 'Africa/Addis_Ababa',
            'CI' => 'Africa/Abidjan',
            'GH' => 'Africa/Accra',
            'KE' => 'Africa/Nairobi',
            'MA' => 'Africa/Casablanca',
            'NG' => 'Africa/Lagos',
            'ZA' => 'Africa/Johannesburg',
            'TZ' => 'Africa/Dar_es_Salaam',
            'TN' => 'Africa/Tunis',
            'UG' => 'Africa/Kampala',

            // Asia
            'AE' => 'Asia/Dubai',
            'CN' => 'Asia/Shanghai',
            'IN' => 'Asia/Kolkata',
            'ID' => 'Asia/Jakarta',
            'IQ' => 'Asia/Baghdad',
            'IR' => 'Asia/Tehran',
            'IL' => 'Asia/Jerusalem',
            'JP' => 'Asia/Tokyo',
            'JO' => 'Asia/Amman',
            'KZ' => 'Asia/Almaty',
            'KR' => 'Asia/Seoul',
            'MY' => 'Asia/Kuala_Lumpur',
            'PH' => 'Asia/Manila',
            'QA' => 'Asia/Qatar',
            'RU' => 'Europe/Moscow',
            'SA' => 'Asia/Riyadh',
            'SG' => 'Asia/Singapore',
            'TH' => 'Asia/Bangkok',
            'TR' => 'Europe/Istanbul',
            'VN' => 'Asia/Ho_Chi_Minh',

            // Europe
            'AL' => 'Europe/Tirane',
            'AT' => 'Europe/Vienna',
            'BE' => 'Europe/Brussels',
            'BG' => 'Europe/Sofia',
            'CH' => 'Europe/Zurich',
            'CZ' => 'Europe/Prague',
            'DE' => 'Europe/Berlin',
            'DK' => 'Europe/Copenhagen',
            'EE' => 'Europe/Tallinn',
            'ES' => 'Europe/Madrid',
            'FI' => 'Europe/Helsinki',
            'FR' => 'Europe/Paris',
            'GB' => 'Europe/London',
            'GR' => 'Europe/Athens',
            'HR' => 'Europe/Zagreb',
            'HU' => 'Europe/Budapest',
            'IE' => 'Europe/Dublin',
            'IT' => 'Europe/Rome',
            'LT' => 'Europe/Vilnius',
            'LU' => 'Europe/Luxembourg',
            'LV' => 'Europe/Riga',
            'NL' => 'Europe/Amsterdam',
            'NO' => 'Europe/Oslo',
            'PL' => 'Europe/Warsaw',
            'PT' => 'Europe/Lisbon',
            'RO' => 'Europe/Bucharest',
            'SE' => 'Europe/Stockholm',
            'SI' => 'Europe/Ljubljana',
            'SK' => 'Europe/Bratislava',

            // North America
            'BS' => 'America/Nassau',
            'CA' => 'America/Toronto',
            'CR' => 'America/Costa_Rica',
            'CU' => 'America/Havana',
            'DO' => 'America/Santo_Domingo',
            'GT' => 'America/Guatemala',
            'HN' => 'America/Tegucigalpa',
            'JM' => 'America/Jamaica',
            'MX' => 'America/Mexico_City',
            'PA' => 'America/Panama',
            'US' => 'America/New_York',

            // South America
            'AR' => 'America/Argentina/Buenos_Aires',
            'BO' => 'America/La_Paz',
            'BR' => 'America/Sao_Paulo',
            'CL' => 'America/Santiago',
            'CO' => 'America/Bogota',
            'EC' => 'America/Guayaquil',
            'PE' => 'America/Lima',
            'PY' => 'America/Asuncion',
            'UY' => 'America/Montevideo',
            'VE' => 'America/Caracas',

            // Oceania
            'AU' => 'Australia/Sydney',
            'FJ' => 'Pacific/Fiji',
            'NZ' => 'Pacific/Auckland',
            'PG' => 'Pacific/Port_Moresby',
            'WS' => 'Pacific/Apia'
        ];

        return $map[$countryCode] ?? 'UTC';
    }

    // Preferred Paper Settings Methods
    public function getPreferredPaperSize(): ?string
    {
        return $this->preferredPaperSize;
    }

    public function setPreferredPaperSize(?string $preferredPaperSize): static
    {
        $this->preferredPaperSize = $preferredPaperSize;
        return $this;
    }

    public function getPreferredPaperOrientation(): ?string
    {
        return $this->preferredPaperOrientation;
    }

    public function setPreferredPaperOrientation(?string $preferredPaperOrientation): static
    {
        $this->preferredPaperOrientation = $preferredPaperOrientation;
        return $this;
    }

    /**
     * Prüft ob der Benutzer mindestens einen aktiven File Transfer (Hot Folder) eingerichtet hat
     */
    public function hasActiveFileTransfer(): bool
    {
        foreach ($this->fileTransferCredentials as $credential) {
            if ($credential->isActive()) {
                return true;
            }
        }
        return false;
    }

}
