<?php

namespace App\Command;

use App\Entity\User;
use App\Event\UserRegisteredEvent;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:create-user',
    description: 'Creates a new user account',
)]
class CreateUserCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private EventDispatcherInterface $eventDispatcher,
        private UuidService $uuidService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'User email')
            ->addArgument('password', InputArgument::REQUIRED, 'User password')
            ->addArgument('roles', InputArgument::OPTIONAL | InputArgument::IS_ARRAY,
                'User roles (separate multiple roles with space)', ['ROLE_USER'])
            ->addOption('demo', null, InputOption::VALUE_NONE, 'Create user as demo account');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = $input->getArgument('email');
        $password = $input->getArgument('password');
        $roles = $input->getArgument('roles');

        // Validate email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Invalid email');
            return Command::FAILURE;
        }

        // Check if user already exists
        $existingUser = $this->entityManager->getRepository(User::class)->findOneBy(['emailAddress' => $email]);
        if ($existingUser) {
            $io->error('User with this email already exists');
            return Command::FAILURE;
        }

        // Create new user
        $user = new User();
        $user->setEmailAddress($email);
        $user->setRoles($roles);

        // Initialize required fields
        $user->setFailedLoginAttempts(0);
        $now = new DateTime();
        $user->setMtime($now);
        $user->setCtime($now);

        // Hash password
        $hashedPassword = $this->passwordHasher->hashPassword($user, $password);
        $user->setPassword($hashedPassword);

        // Check if demo option is set
        if ($input->getOption('demo')) {
            $user->setIsDemoAccount(true);
        }

        // Save user
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Dispatch user registered event
        $event = new UserRegisteredEvent($user);
        $this->eventDispatcher->dispatch($event, UserRegisteredEvent::NAME);

        $successMessage = sprintf('Successfully created user: %s with roles: %s', $email, implode(', ', $roles));
        if ($user->isDemoAccount()) {
            $successMessage .= ' (Demo Account)';
        }
        $io->success($successMessage);

        return Command::SUCCESS;
    }
}
