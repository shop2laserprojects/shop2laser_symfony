<?php

namespace App\Command;

use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:delete-users',
    description: 'Delete one or multiple users by email addresses'
)]
class DeleteUsersCommand extends Command
{
    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'emails',
                InputArgument::IS_ARRAY | InputArgument::REQUIRED,
                'Email addresses of users to delete (space separated)'
            )
            ->addOption(
                'dry-run',
                null,
                InputOption::VALUE_NONE,
                'Show what would be deleted without actually deleting'
            )
            ->addOption('force', null, InputOption::VALUE_NONE, 'Skip confirmation prompt');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $emails = $input->getArgument('emails');
        $dryRun = $input->getOption('dry-run');
        $force = $input->getOption('force');

        $io->title('Delete Users');

        if ($dryRun) {
            $io->warning('DRY RUN MODE - No changes will be made');
        }

        // Find all users
        $users = [];
        $notFound = [];

        foreach ($emails as $email) {
            $user = $this->userRepository->findOneBy(['emailAddress' => $email]);
            if ($user) {
                $users[] = $user;
            } else {
                $notFound[] = $email;
            }
        }

        // Report not found users
        if (!empty($notFound)) {
            $io->warning('The following email addresses were not found:');
            foreach ($notFound as $email) {
                $io->text("  - {$email}");
            }
        }

        // If no users found, exit
        if (empty($users)) {
            $io->error('No users found to delete');
            return Command::FAILURE;
        }

        // Display users to be deleted
        $io->section('Users to be deleted:');

        $table = [];
        foreach ($users as $user) {
            $subscription = $user->getSubscription();
            $table[] = [
                $user->getUuid(),
                $user->getEmailAddress(),
                $user->getCompanyName() ?? '-',
                $subscription ? $subscription->getPlan()->value : 'None',
                $subscription && $subscription->getStripeCustomerId() ? 'Yes' : 'No',
            ];
        }

        $io->table(
            ['UUID', 'Email', 'Company', 'Plan', 'Stripe Customer'],
            $table
        );

        // Confirmation
        if (!$force && !$dryRun) {
            $io->warning([
                'This will permanently delete:',
                '- The user accounts',
                '- All associated subscriptions',
                '- All tasks',
                '- All orders',
                '- All colors',
                '- All usage events',
                '- All other related data',
                '',
                'NOTE: This will NOT cancel Stripe subscriptions!',
                'You must cancel those manually in Stripe Dashboard if needed.',
            ]);

            if (!$io->confirm('Are you sure you want to delete these users?', false)) {
                $io->info('Operation cancelled');
                return Command::SUCCESS;
            }
        }

        // Delete users
        if (!$dryRun) {
            $io->section('Deleting users...');

            foreach ($users as $user) {
                try {
                    $email = $user->getEmailAddress();
                    $stripeCustomerId = $user->getSubscription()?->getStripeCustomerId();
                    $userId = $user->getUuid();

                    // Manually delete entities that don't have CASCADE yet
                    // This is a pragmatic solution until all entities are updated

                    // Delete password reset tokens
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM password_reset_token WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Delete email change requests
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM email_change_request WHERE user_uuid = :userId',
                        ['userId' => $userId]
                    );

                    // Delete API tokens
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM api_token WHERE user_uuid = :userId',
                        ['userId' => $userId]
                    );

                    // Delete API service access
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM api_service_access WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Delete images
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM image WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Delete order positions (must be before orders)
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM order_position WHERE order_id IN (SELECT uuid FROM `order` WHERE user_id = :userId)',
                        ['userId' => $userId]
                    );

                    // Delete orders
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM `order` WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Delete order import jobs
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM order_import_job WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Delete products
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM grid_product WHERE grid_id IN (SELECT uuid FROM grid WHERE user_id = :userId)',
                        ['userId' => $userId]
                    );
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM product WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Delete grids BEFORE lasers (grid.laser_id references laser without CASCADE)
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM grid WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Delete lasers
                    $this->entityManager->getConnection()->executeStatement(
                        'DELETE FROM laser WHERE user_id = :userId',
                        ['userId' => $userId]
                    );

                    // Remove user (CASCADE will handle: tasks (via user_id), colors, email_verification_token, subscription, usage_events)
                    $this->entityManager->remove($user);
                    $this->entityManager->flush();


                    $io->text("✅ Deleted user: {$email}");

                    if ($stripeCustomerId) {
                        $io->text("   ⚠️  Stripe Customer ID: {$stripeCustomerId} (NOT cancelled - do this manually!)");
                    }
                } catch (\Exception $e) {
                    $io->error("Failed to delete user {$user->getEmailAddress()}: {$e->getMessage()}");

                    // Note: If EntityManager is closed, we can't continue with remaining users
                    // But we still report this user as failed and continue the loop
                    continue;
                }
            }

            $io->success(count($users) . ' user(s) deleted successfully');
        } else {
            $io->info('DRY RUN: Would delete ' . count($users) . ' user(s)');
        }

        // Final warnings
        if (!$dryRun && !empty(array_filter($users, fn($u) => $u->getSubscription()?->getStripeCustomerId()))) {
            $io->warning([
                'IMPORTANT: Remember to cancel Stripe subscriptions manually!',
                'Go to: https://dashboard.stripe.com/customers',
            ]);
        }

        return Command::SUCCESS;
    }
}
