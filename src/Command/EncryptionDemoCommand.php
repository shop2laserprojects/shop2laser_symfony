<?php

namespace App\Command;

use App\Service\EncryptionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:encryption-demo',
    description: 'Demonstrates encryption and decryption of a text',
)]
class EncryptionDemoCommand extends Command
{
    public function __construct(
        private EncryptionService $encryptionService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('text', InputArgument::REQUIRED, 'Text to encrypt/decrypt');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $text = $input->getArgument('text');

        $io->title('Encryption/Decryption Demo');

        $io->section('Original Text');
        $io->text($text);

        // Encrypt the text
        $encrypted = $this->encryptionService->encrypt($text);
        $io->section('Encrypted Text');
        $io->text($encrypted);

        // Decrypt the encrypted text
        $decrypted = $this->encryptionService->decrypt($encrypted);
        $io->section('Decrypted Text');
        $io->text($decrypted);

        // Verify
        $io->section('Verification');
        if ($text === $decrypted) {
            $io->success('Original text and decrypted text match!');
        } else {
            $io->error('Original text and decrypted text do NOT match!');
        }

        return Command::SUCCESS;
    }
}
