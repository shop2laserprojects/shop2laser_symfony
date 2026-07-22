<?php

namespace App\Command;

use App\Repository\OrderRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:cleanup-orders',
    description: 'Delete all orders from a specific user',
)]
class CleanupOrdersCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private UserRepository $userRepository;
    private OrderRepository $orderRepository;

    public function __construct(
        EntityManagerInterface $entityManager,
        UserRepository $userRepository,
        OrderRepository $orderRepository
    ) {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->userRepository = $userRepository;
        $this->orderRepository = $orderRepository;
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'user-id',
                InputArgument::OPTIONAL,
                'User ID to delete orders from',
                10 // Default user ID
            )
            ->addArgument(
                'confirm',
                InputArgument::OPTIONAL,
                'Type "yes" to confirm deletion',
                'no'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $userId = $input->getArgument('user-id');
        $confirm = $input->getArgument('confirm');

        $io->title('Cleanup Orders');

        // Verify user exists
        $user = $this->userRepository->find($userId);
        if (!$user) {
            $io->error("User not found with ID: {$userId}");
            return Command::FAILURE;
        }

        $io->info("Found user: {$user->getEmailAddress()} (ID: {$user->getUuid()})");

        // Find all orders for this user
        $orders = $this->orderRepository->findBy(['User' => $user]);
        $orderCount = count($orders);

        if ($orderCount === 0) {
            $io->success("No orders found for this user. Nothing to delete.");
            return Command::SUCCESS;
        }

        $io->warning("Found {$orderCount} orders that will be deleted");

        // Require confirmation to proceed
        if (strtolower($confirm) !== 'yes') {
            $io->caution("Deletion not confirmed. Run command again with 'yes' as the second argument to confirm.");
            $io->text("Example: php bin/console app:cleanup-orders {$userId} yes");
            return Command::SUCCESS;
        }

        // Begin transaction
        $this->entityManager->beginTransaction();

        try {
            // Delete all orders (and their positions via cascade)
            foreach ($orders as $order) {
                $this->entityManager->remove($order);
            }

            $this->entityManager->flush();
            $this->entityManager->commit();

            $io->success("Successfully deleted {$orderCount} orders and their positions");
        } catch (Exception $e) {
            $this->entityManager->rollback();
            $io->error("Error deleting orders: " . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}