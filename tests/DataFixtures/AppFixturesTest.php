<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\AppFixtures;
use App\Entity\User;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Entity\Grid;
use App\Entity\Task;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Loader;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Basic test to ensure that the AppFixtures can be loaded without errors
 * and that the seeded data meets minimal requirements.
 */
class AppFixturesTest extends KernelTestCase
{
    public function testLoadFixtures(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get('doctrine')->getManager();

        // Purge & load fixtures
        $loader = new Loader();
        // retrieve the hasher from container
        $hasher = self::getContainer()->get('security.user_password_hasher');
        
        $loader->addFixture(new AppFixtures($hasher));
        
        $purger = new ORMPurger();
        $executor = new ORMExecutor($em, $purger);
        $executor->execute($loader->getFixtures());

        // Now run some basic checks
        $userRepo            = $em->getRepository(User::class);
        $productRepo         = $em->getRepository(Product::class);
        $orderRepo           = $em->getRepository(Order::class);
        $orderPositionRepo   = $em->getRepository(OrderPosition::class);
        $gridRepo            = $em->getRepository(Grid::class);
        $taskRepo            = $em->getRepository(Task::class);

        // Basic counts
        $this->assertGreaterThanOrEqual(3, count($userRepo->findAll()), 'At least 3 Users should be loaded.');
        $this->assertGreaterThanOrEqual(1, count($productRepo->findAll()), 'Products should be loaded.');
        $this->assertGreaterThanOrEqual(1, count($orderRepo->findAll()), 'Orders should be loaded.');
        $this->assertGreaterThanOrEqual(1, count($orderPositionRepo->findAll()), 'OrderPositions should be loaded.');
        $this->assertGreaterThanOrEqual(1, count($gridRepo->findAll()), 'Grids should be loaded.');
        $this->assertGreaterThanOrEqual(1, count($taskRepo->findAll()), 'Tasks should be loaded.');
    }
}
