<?php

namespace App\Command;

use App\Repository\UserRepository;
use App\Service\DemoDataService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:import:demo:orders',
    description: 'Generate demo orders for demo accounts',
)]
class ImportDemoOrdersCommand extends Command
{
    public function __construct(
        private UserRepository $userRepository,
        private DemoDataService $demoDataService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('user-uuid', null, InputOption::VALUE_REQUIRED, 'UUID of the demo user to generate orders for')
            ->addOption('all-demo-users', null, InputOption::VALUE_NONE, 'Generate orders for all demo users')
            ->addOption('count', null, InputOption::VALUE_REQUIRED, 'Number of orders to generate', 5);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $userUuid = $input->getOption('user-uuid');
        $allDemoUsers = $input->getOption('all-demo-users');
        $count = (int)$input->getOption('count');

        if (!$userUuid && !$allDemoUsers) {
            $io->error('Please provide either --user-uuid or --all-demo-users option');
            return Command::FAILURE;
        }

        $users = [];
        if ($allDemoUsers) {
            // Find all demo users
            $users = $this->userRepository->findBy(['isDemoAccount' => true]);
            if (empty($users)) {
                $io->warning('No demo users found');
                return Command::SUCCESS;
            }
        } elseif ($userUuid) {
            $user = $this->userRepository->findOneBy(['uuid' => $userUuid]);
            if (!$user) {
                $io->error('User with UUID ' . $userUuid . ' not found');
                return Command::FAILURE;
            }
            if (!$user->isDemoAccount()) {
                $io->error('User is not a demo account');
                return Command::FAILURE;
            }
            $users = [$user];
        }

        $totalGenerated = 0;

        foreach ($users as $user) {
            $io->section('Generating demo orders for user ' . $user->getEmailAddress());

            // Use DemoDataService to generate orders
            $generatedCount = $this->demoDataService->generateDemoOrdersForUser($user, $count);

            $io->success('Generated ' . $generatedCount . ' demo orders for user ' . $user->getEmailAddress());
            $totalGenerated += $generatedCount;
        }

        $io->success('Total demo orders generated: ' . $totalGenerated);
        return Command::SUCCESS;
    }
}
