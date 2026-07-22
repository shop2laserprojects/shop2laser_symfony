<?php

namespace App\EventListener;

use App\Entity\ApiCredential;
use App\Entity\ApiServiceAccess;
use App\Entity\Color;
use App\Entity\Coupon;
use App\Entity\EmailVerificationToken;
use App\Entity\Font;
use App\Entity\Grid;
use App\Entity\Image;
use App\Entity\Laser;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\PasswordResetToken;
use App\Entity\Product;
use App\Entity\ProductChannel;
use App\Entity\Subscription;
use App\Entity\Task;
use App\Entity\UsageEvent;
use App\Entity\User;
use App\Service\UuidService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;

/**
 * Entity listener to automatically set UUID for entities
 */
#[AsEntityListener(event: Events::prePersist, entity: Order::class)]
#[AsEntityListener(event: Events::prePersist, entity: Task::class)]
#[AsEntityListener(event: Events::prePersist, entity: OrderPosition::class)]
#[AsEntityListener(event: Events::prePersist, entity: Product::class)]
#[AsEntityListener(event: Events::prePersist, entity: ProductChannel::class)]
#[AsEntityListener(event: Events::prePersist, entity: Grid::class)]
#[AsEntityListener(event: Events::prePersist, entity: Laser::class)]
#[AsEntityListener(event: Events::prePersist, entity: Image::class)]
#[AsEntityListener(event: Events::prePersist, entity: Font::class)]
#[AsEntityListener(event: Events::prePersist, entity: Color::class)]
#[AsEntityListener(event: Events::prePersist, entity: ApiCredential::class)]
#[AsEntityListener(event: Events::prePersist, entity: ApiServiceAccess::class)]
#[AsEntityListener(event: Events::prePersist, entity: User::class)]
#[AsEntityListener(event: Events::prePersist, entity: Subscription::class)]
#[AsEntityListener(event: Events::prePersist, entity: PasswordResetToken::class)]
#[AsEntityListener(event: Events::prePersist, entity: EmailVerificationToken::class)]
#[AsEntityListener(event: Events::prePersist, entity: Coupon::class)]
#[AsEntityListener(event: Events::prePersist, entity: UsageEvent::class)]
class UuidListener
{
    private UuidService $uuidService;

    public function __construct(UuidService $uuidService)
    {
        $this->uuidService = $uuidService;
    }

    public function prePersist(object $entity, PrePersistEventArgs $event): void
    {
        // Skip if UUID is already set
        if (method_exists($entity, 'getUuid') && $entity->getUuid() !== null) {
            return;
        }

        // Generate and set UUID
        if (method_exists($entity, 'setUuid')) {
            $entity->setUuid($this->uuidService->generateUuid());
        }
    }
}
