<?php

namespace App\Command;

use App\Config\ApiServices;
use App\Entity\ApiServiceAccess;
use App\Repository\ApiServiceAccessRepository;
use App\Repository\UserRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:api-access:manage',
    description: 'Manage API service access grants for users',
)]
class ManageApiAccessCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private ApiServiceAccessRepository $apiServiceAccessRepository
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, 'Action to perform: list, grant, revoke')
            ->addArgument('user-uuid', InputArgument::OPTIONAL, 'UUID of the user')
            ->addArgument('service', InputArgument::OPTIONAL, 'API service to grant or revoke access to')
            ->addOption('all-users', null, InputOption::VALUE_NONE, 'Perform action for all users')
            ->addOption('reason', null, InputOption::VALUE_OPTIONAL, 'Reason for granting access', 'manual')
            ->addOption('expires', null, InputOption::VALUE_OPTIONAL, 'Expiration date (YYYY-MM-DD format)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $action = $input->getArgument('action');
        $userUuid = $input->getArgument('user-uuid');
        $service = $input->getArgument('service');
        $allUsers = $input->getOption('all-users');
        $reason = $input->getOption('reason');
        $expires = $input->getOption('expires');

        // Validate action
        if (!in_array($action, ['list', 'grant', 'revoke'])) {
            $io->error('Invalid action. Use "list", "grant", or "revoke".');
            return Command::FAILURE;
        }

        // For grant and revoke, service is required
        if (($action === 'grant' || $action === 'revoke') && !$service) {
            $io->error('Service is required for grant and revoke actions.');
            return Command::FAILURE;
        }

        // Validate service if provided
        if ($service && !in_array($service, array_keys(ApiServices::getAvailableServices()))) {
            $io->error('Invalid service. Available services: ' . implode(', ',
                    array_keys(ApiServices::getAvailableServices())));
            return Command::FAILURE;
        }

        // Get user(s)
        $users = [];

        if ($allUsers) {
            $users = $this->userRepository->findAll();
            if (empty($users)) {
                $io->warning('No users found in the system.');
                return Command::SUCCESS;
            }
        } elseif ($userUuid) {
            $user = $this->userRepository->findOneBy(['uuid' => $userUuid]);
            if (!$user) {
                $io->error("User with UUID $userUuid not found.");
                return Command::FAILURE;
            }
            $users = [$user];
        } else {
            $io->error('Either --all-users or user-uuid must be provided.');
            return Command::FAILURE;
        }

        // Convert expires date string to DateTime
        $expiresAt = null;
        if ($expires) {
            try {
                $expiresAt = new DateTime($expires);
            } catch (Exception $e) {
                $io->error('Invalid expiration date format. Use YYYY-MM-DD.');
                return Command::FAILURE;
            }
        }

        // Perform action
        switch ($action) {
            case 'list':
                return $this->listAccess($io, $users, $service);

            case 'grant':
                return $this->grantAccess($io, $users, $service, $reason, $expiresAt);

            case 'revoke':
                return $this->revokeAccess($io, $users, $service);

            default:
                $io->error('Invalid action');
                return Command::FAILURE;
        }
    }

    private function listAccess(SymfonyStyle $io, array $users, ?string $specificService = null): int
    {
        $io->title('Listing API service access grants');

        foreach ($users as $user) {
            $io->section("User: {$user->getEmailAddress()} (UUID: {$user->getUuid()})");

            $grants = $this->apiServiceAccessRepository->findActiveAccessForUser($user);

            if (empty($grants)) {
                $io->text('No manual API service access grants.');
                continue;
            }

            $rows = [];
            foreach ($grants as $grant) {
                if ($specificService && $grant->getService() !== $specificService) {
                    continue;
                }

                $rows[] = [
                    $grant->getService(),
                    $grant->getAccessReason(),
                    $grant->getExpiresAt() ? $grant->getExpiresAt()->format('Y-m-d') : 'Never',
                    $grant->getCreatedAt()->format('Y-m-d H:i:s')
                ];
            }

            if (empty($rows)) {
                if ($specificService) {
                    $io->text("No manual access grant for $specificService service.");
                } else {
                    $io->text('No manual API service access grants.');
                }
                continue;
            }

            $io->table(
                ['Service', 'Reason', 'Expires', 'Created At'],
                $rows
            );
        }

        return Command::SUCCESS;
    }

    private function grantAccess(
        SymfonyStyle $io,
        array $users,
        string $service,
        string $reason,
        ?DateTime $expiresAt
    ): int {
        $io->title("Granting access to $service service");

        $grantedCount = 0;
        $skippedCount = 0;

        foreach ($users as $user) {
            $io->section("User: {$user->getEmailAddress()} (UUID: {$user->getUuid()})");

            // Check if user already has access to this service
            if ($this->apiServiceAccessRepository->hasManualAccess($user, $service)) {
                $io->warning("User already has manual access to $service service. Skipping.");
                $skippedCount++;
                continue;
            }

            // Create new access grant
            $access = new ApiServiceAccess();
            $access->setUser($user);
            $access->setService($service);
            $access->setAccessReason($reason);
            $access->setExpiresAt($expiresAt);
            $access->setCreatedAt(new DateTime());
            $access->setUpdatedAt(new DateTime());

            $this->entityManager->persist($access);
            $this->entityManager->flush();

            $io->success("Granted $service access to user {$user->getEmailAddress()}");
            $grantedCount++;
        }

        $io->success("Completed: $grantedCount users granted access, $skippedCount users skipped.");

        return Command::SUCCESS;
    }

    private function revokeAccess(SymfonyStyle $io, array $users, string $service): int
    {
        $io->title("Revoking access to $service service");

        $revokedCount = 0;
        $skippedCount = 0;

        foreach ($users as $user) {
            $io->section("User: {$user->getEmailAddress()} (UUID: {$user->getUuid()})");

            $grants = $this->apiServiceAccessRepository->createQueryBuilder('a')
                ->where('a.user = :user')
                ->andWhere('a.service = :service')
                ->setParameter('user', $user)
                ->setParameter('service', $service)
                ->getQuery()
                ->getResult();

            if (empty($grants)) {
                $io->warning("User does not have manual access to $service service. Skipping.");
                $skippedCount++;
                continue;
            }

            foreach ($grants as $grant) {
                $this->entityManager->remove($grant);
            }

            $this->entityManager->flush();

            $io->success("Revoked $service access from user {$user->getEmailAddress()}");
            $revokedCount++;
        }

        $io->success("Completed: $revokedCount users had access revoked, $skippedCount users skipped.");

        return Command::SUCCESS;
    }
}
