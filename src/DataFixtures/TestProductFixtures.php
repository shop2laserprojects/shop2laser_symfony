<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Config\OrderStatuses;
use App\Entity\Grid;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\Product;
use DateTimeImmutable;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use RuntimeException;

final class TestProductFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        // 1. Get your existing product (ID 2)
        $product = $manager->getRepository(Product::class)->find(2);
        if (!$product) {
            throw new RuntimeException('Product with ID 2 not found');
        }

        // 2. Get your existing Grid #3
        $grid = $manager->getRepository(Grid::class)->find(3);
        if (!$grid) {
            throw new RuntimeException('Grid with ID 3 not found');
        }

        // 3. Get the user (user_id_id from your product)
        $user = $product->getUserId();
        if (!$user) {
            throw new RuntimeException('User not found for product');
        }

        // 4. Create a test order
        $order = new Order();
        $order->setUser($user);
        $order->setStatus(OrderStatuses::ToProcess);
        $order->setChannel('test');
        $order->setOrderId('TEST-123');
        $order->setFirstname('Test');
        $order->setLastname('User');
        $order->setCtime(new DateTimeImmutable());
        $order->setMtime(new DateTimeImmutable());
        $manager->persist($order);

        // 5. Create order positions (we only need one since the product has both texts)
        $position = new OrderPosition();
        $position->setUserId($user);
        $position->setOrderId($order);
        $position->setProductId($product);
        // Note: Legacy fields (text, color, font, size) have been removed
        // All data is now stored in the elements array only
        $position->setCtime(new DateTimeImmutable());
        $position->setMtime(new DateTimeImmutable());
        $manager->persist($position);

        // 6. Link product to grid if not already linked
        if (!$grid->getProductId()->contains($product)) {
            $grid->addProductId($product);
            $manager->persist($grid);
        }

        $manager->flush();
    }
}
