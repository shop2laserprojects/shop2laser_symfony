<?php

namespace App\Command;

use App\Entity\User;
use App\Service\CustomerNumberService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:generate-customer-numbers',
    description: 'Generate customer numbers for all existing users who don\'t have one'
)]
class GenerateCustomerNumbersCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomerNumberService $customerNumberService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be done without actually doing it')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Force generation even if customer numbers already exist')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $isDryRun = $input->getOption('dry-run');
        $force = $input->getOption('force');

        $io->title('Generate Customer Numbers for Existing Users');

        // Find all users without customer numbers (or all users if force is used)
        $queryBuilder = $this->entityManager->getRepository(User::class)->createQueryBuilder('u');
        
        if (!$force) {
            $queryBuilder->where('u.customerNumber IS NULL');
        }
        
        $users = $queryBuilder->getQuery()->getResult();

        if (empty($users)) {
            $io->success('No users found that need customer numbers.');
            return Command::SUCCESS;
        }

        $io->note(sprintf('Found %d users that need customer numbers.', count($users)));

        if ($isDryRun) {
            $io->warning('DRY RUN MODE - No changes will be made');
        }

        $processed = 0;
        $errors = 0;

        foreach ($users as $user) {
            try {
                $oldCustomerNumber = $user->getCustomerNumber();
                
                if (!$isDryRun) {
                    // Generate customer number based on registration date
                    $registrationYear = $user->getCtime() ? $user->getCtime()->format('Y') : date('Y');
                    $customerNumber = $this->customerNumberService->generateCustomerNumber($registrationYear);
                    $user->setCustomerNumber($customerNumber);
                } else {
                    // For dry run, just generate a sample number
                    $registrationYear = $user->getCtime() ? $user->getCtime()->format('Y') : date('Y');
                    $customerNumber = $this->customerNumberService->generateCustomerNumber($registrationYear);
                }

                if ($force && $oldCustomerNumber) {
                    $io->writeln(sprintf(
                        '  User %s (%s): %s -> %s',
                        $user->getEmailAddress(),
                        $user->getUuid(),
                        $oldCustomerNumber ?: 'NULL',
                        $customerNumber
                    ));
                } else {
                    $io->writeln(sprintf(
                        '  User %s (%s): %s',
                        $user->getEmailAddress(),
                        $user->getUuid(),
                        $customerNumber
                    ));
                }

                $processed++;

                // Batch processing to avoid memory issues
                if (!$isDryRun && $processed % 50 === 0) {
                    $this->entityManager->flush();
                    $io->writeln(sprintf('  Processed %d users...', $processed));
                }

            } catch (\Exception $e) {
                $io->error(sprintf(
                    'Error processing user %s: %s',
                    $user->getEmailAddress(),
                    $e->getMessage()
                ));
                $errors++;
            }
        }

        // Final flush
        if (!$isDryRun && $processed > 0) {
            $this->entityManager->flush();
        }

        if ($isDryRun) {
            $io->success(sprintf(
                'DRY RUN completed. Would have processed %d users with %d errors.',
                $processed,
                $errors
            ));
        } else {
            if ($errors === 0) {
                $io->success(sprintf(
                    'Successfully generated customer numbers for %d users.',
                    $processed
                ));
            } else {
                $io->warning(sprintf(
                    'Processed %d users with %d errors. Please check the error messages above.',
                    $processed,
                    $errors
                ));
            }
        }

        return Command::SUCCESS;
    }
}
