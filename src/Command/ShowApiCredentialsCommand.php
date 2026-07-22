<?php

namespace App\Command;

use App\Repository\ApiCredentialRepository;
use App\Repository\UserRepository;
use App\Service\EncryptionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:show-api-credentials',
    description: 'Shows API credentials for a user, including decrypted passwords (FOR DEBUGGING ONLY)',
)]
class ShowApiCredentialsCommand extends Command
{
    public function __construct(
        private ApiCredentialRepository $apiCredentialRepository,
        private UserRepository $userRepository,
        private EncryptionService $encryptionService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('user-id', InputArgument::REQUIRED, 'User ID or UUID')
            ->addArgument('service', InputArgument::OPTIONAL, 'Service name (e.g. shopify, etsy)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $userId = $input->getArgument('user-id');
        $serviceName = $input->getArgument('service');

        // Find user
        $user = $this->userRepository->find($userId);
        if (!$user) {
            $io->error('User not found');
            return Command::FAILURE;
        }

        // Get credentials
        $criteria = ['user' => $user];
        if ($serviceName) {
            $criteria['service'] = $serviceName;
        }
        $credentials = $this->apiCredentialRepository->findBy($criteria);

        if (count($credentials) === 0) {
            $io->warning('No API credentials found for this user' . ($serviceName ? ' and service' : ''));
            return Command::FAILURE;
        }

        // Display credentials
        $io->title('API Credentials for User: ' . $user->getEmailAddress());

        $io->warning('SECURITY WARNING: This command displays decrypted passwords and tokens! For debugging only!');

        foreach ($credentials as $credential) {
            $io->section('Service: ' . $credential->getService());

            $io->table(
                ['Property', 'Value'],
                [
                    ['UUID', $credential->getUuid()],
                    ['Username', $credential->getUsername()],
                    ['Encrypted Password', $credential->getEncryptedPassword()],
                    ['Decrypted Password', $credential->getPassword()], // This is already decrypted by the listener
                    ['Additional Params', json_encode($credential->getAdditionalParams(), JSON_PRETTY_PRINT)],
                    ['Created', $credential->getCtime()->format('Y-m-d H:i:s')],
                    ['Modified', $credential->getMtime()->format('Y-m-d H:i:s')],
                ]
            );

            // Special handling for token in additionalParams
            if (isset($credential->getAdditionalParams()['token'])) {
                $io->info('Token found in additionalParams: ' . $credential->getAdditionalParams()['token']);
            }
        }

        $io->success('Credentials displayed successfully.');

        return Command::SUCCESS;
    }
}
