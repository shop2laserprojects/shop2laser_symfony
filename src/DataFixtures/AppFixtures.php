<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Config\GridOrientations;
use App\Config\OrderStatuses;
use App\Config\TaskStatuses;
use App\Entity\Grid;
use App\Entity\Laser;
use App\Entity\Order;
use App\Entity\OrderPosition;
use App\Entity\Product;
use App\Entity\Task;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Seeds the database with demo data for local development or tests.
 */
final class AppFixtures extends Fixture
{
    private const NUM_USERS = 3;
    private const NUM_PRODUCTS_PER_USER = 5;
    private const NUM_ORDERS_PER_USER = 5;
    private const NUM_POSITIONS_PER_ORDER = 5;
    private const NUM_GRIDS_PER_USER = 5;
    private const NUM_TASKS_PER_GRID = 5;

    public function __construct(
        private UserPasswordHasherInterface $hasher
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create();

        // 1. Create Users (all with password = "password")
        $this->loadUsers($manager, $faker);

        // 2. Create Products and any element data as JSON if needed
        $this->loadProducts($manager, $faker);

        // 3. Create Grids with random assigned Products
        $this->loadGridsAndTasks($manager, $faker);

        // 4. Create Lasers with some duplicate hot folders
        $this->loadLasers($manager, $faker);

        // 5. Create Orders + OrderPositions
        $this->loadOrders($manager, $faker);

        $manager->flush();
    }

    private function loadUsers(ObjectManager $manager, Generator $faker): void
    {
        for ($i = 1; $i <= self::NUM_USERS; $i++) {
            $user = new User();
            $user->setEmailAddress($faker->unique()->safeEmail());

            // Let Symfony hash the "password":
            $hashedPassword = $this->hasher->hashPassword($user, 'password');
            $user->setPassword($hashedPassword);

            $user->setFailedLoginAttempts($faker->numberBetween(0, 5));
            $user->setLastLoginTime($faker->dateTimeBetween('-30 days', 'now'));

            $now = $faker->dateTimeBetween('-30 days', 'now');
            $user->setCtime($now);
            $user->setMtime($now);

            // user 1 => ADMIN, others => normal user role
            $user->setRoles($i === 1 ? ['ROLE_ADMIN'] : ['ROLE_USER']);

            $manager->persist($user);
            $this->addReference("user_$i", $user);
        }
    }

    private function loadProducts(ObjectManager $manager, Generator $faker): void
    {
        for ($i = 1; $i <= self::NUM_USERS; $i++) {
            /** @var User $user */
            $user = $this->getReference("user_$i", User::class);

            for ($p = 1; $p <= self::NUM_PRODUCTS_PER_USER; $p++) {
                $product = new Product();
                $product->setUserId($user);
                $product->setName($faker->words(2, true) . ' - ' . $faker->colorName() . ' ' . $faker->word());
                $product->setWidth($faker->randomFloat(2, 10, 100));
                $product->setHeight($faker->randomFloat(2, 10, 100));

                // If you need "elements," you can set them as an array:
                $product->setElements([]);

                $now = $faker->dateTimeBetween('-30 days', 'now');
                $product->setCtime($now);
                $product->setMtime($now);

                $manager->persist($product);
                $this->addReference("user_{$i}_product_{$p}", $product);
            }
        }
    }

    private function loadGridsAndTasks(ObjectManager $manager, Generator $faker): void
    {
        for ($i = 1; $i <= self::NUM_USERS; $i++) {
            /** @var User $user */
            $user = $this->getReference("user_$i", User::class);

            for ($g = 1; $g <= self::NUM_GRIDS_PER_USER; $g++) {
                $grid = new Grid();
                $grid->setUserId($user);
                $grid->setName("Grid #{$g} for User {$i}");
                $grid->setWorkSurfaceWidth($faker->randomFloat(2, 50, 500));
                $grid->setWorkSurfaceHeight($faker->randomFloat(2, 50, 500));
                $grid->setStartMarginTop($faker->randomFloat(2, 0, 10));
                $grid->setStartMarginLeft($faker->randomFloat(2, 0, 10));
                $grid->setColumnsMax($faker->numberBetween(1, 10));
                $grid->setRowsMax($faker->numberBetween(1, 10));
                $grid->setColumnMargin($faker->randomFloat(2, 0, 5));
                $grid->setRowMargin($faker->randomFloat(2, 0, 5));
                $grid->setProductOrientation(
                    $faker->randomElement(GridOrientations::cases())
                );

                $now = $faker->dateTimeBetween('-30 days', 'now');
                $grid->setCtime($now);
                $grid->setMtime($now);

                // Link a few random Products
                for ($loop = 1; $loop <= $faker->numberBetween(1, self::NUM_PRODUCTS_PER_USER); $loop++) {
                    $prodIdx = $faker->numberBetween(1, self::NUM_PRODUCTS_PER_USER);
                    /** @var Product $someProduct */
                    $someProduct = $this->getReference("user_{$i}_product_{$prodIdx}", Product::class);
                    $grid->addProductId($someProduct);
                }

                $manager->persist($grid);

                // Create tasks for each grid
                for ($t = 1; $t <= self::NUM_TASKS_PER_GRID; $t++) {
                    $task = new Task();
                    $task->setUserId($user);
                    $task->setGridId($grid);

                    $task->setStatus($faker->randomElement(TaskStatuses::cases()));
                    $task->setCtime($now);
                    $task->setMtime($now);

                    $manager->persist($task);
                }
            }
        }
    }

    private function loadLasers(ObjectManager $manager, Generator $faker): void
    {
        // Definiere einige Hot Folder Namen, die mehrfach verwendet werden sollen
        $duplicateHotFolders = ['shared_laser', 'production_laser', 'test_laser'];
        $manufacturers = ['Epilog', 'Trotec', 'Universal', 'Omtech', 'Boss'];

        for ($i = 1; $i <= self::NUM_USERS; $i++) {
            /** @var User $user */
            $user = $this->getReference("user_$i", User::class);

            // Erstelle 5 Laser pro Benutzer
            for ($l = 1; $l <= 5; $l++) {
                $laser = new Laser();
                $laser->setUserId($user);
                $laser->setName($faker->company() . ' Laser ' . $l);
                $laser->setWorkSurfaceWidth($faker->randomFloat(2, 300, 1600));
                $laser->setWorkSurfaceHeight($faker->randomFloat(2, 200, 1000));
                $laser->setManufacturer($faker->randomElement($manufacturers));
                $laser->setModel($faker->word() . ' ' . $faker->numberBetween(100, 500));

                // Für die ersten 3 Laser verwende doppelte Hot Folder
                if ($l <= 3) {
                    $laser->setExportFolder($faker->randomElement($duplicateHotFolders));
                } else {
                    // Für die anderen verwende eindeutige Namen
                    $laser->setExportFolder('laser_' . $user->getUuid() . '_' . $l);
                }

                $now = $faker->dateTimeBetween('-30 days', 'now');
                $laser->setCtime($now);
                $laser->setMtime($now);

                $manager->persist($laser);
            }
        }
    }

    private function loadOrders(ObjectManager $manager, Generator $faker): void
    {
        for ($i = 1; $i <= self::NUM_USERS; $i++) {
            /** @var User $user */
            $user = $this->getReference("user_$i", User::class);

            for ($o = 1; $o <= self::NUM_ORDERS_PER_USER; $o++) {
                $order = new Order();
                $order->setUser($user);
                $order->setStatus($faker->randomElement(OrderStatuses::cases()));
                $order->setChannel($faker->randomElement(['online', 'phone', 'retail']));
                $order->setOrderId('ORD-' . $faker->unique()->numberBetween(1000, 9999));
                $order->setFirstname($faker->firstName());
                $order->setLastname($faker->lastName());

                $now = $faker->dateTimeBetween('-30 days', 'now');
                $order->setCtime($now);
                $order->setMtime($now);

                $manager->persist($order);

                // Each order has multiple positions
                for ($pos = 1; $pos <= self::NUM_POSITIONS_PER_ORDER; $pos++) {
                    $position = new OrderPosition();
                    $position->setUserId($user);
                    $position->setOrderId($order);

                    // attach a random product
                    $prodIndex = $faker->numberBetween(1, self::NUM_PRODUCTS_PER_USER);
                    /** @var Product $product */
                    $product = $this->getReference("user_{$i}_product_{$prodIndex}", Product::class);
                    $position->setProductId($product);

                    // Note: Legacy fields (text, color, font, size, icon) have been removed
                    // All data is now stored in the elements array only

                    $posTime = $faker->dateTimeBetween('-30 days', 'now');
                    $position->setCtime($posTime);
                    $position->setMtime($posTime);

                    $manager->persist($position);
                }
            }
        }
    }
}
