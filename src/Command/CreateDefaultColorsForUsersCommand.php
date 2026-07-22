<?php

namespace App\Command;

use App\Entity\Color;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:create-default-colors',
    description: 'Creates default colors for all existing users who don\'t have them yet',
)]
class CreateDefaultColorsForUsersCommand extends Command
{
    private EntityManagerInterface $entityManager;

    private array $defaultColors = [
        ['code' => '00', 'hexValue' => '#000000', 'name' => 'black'],
        ['code' => '01', 'hexValue' => '#0000ff', 'name' => 'blue'],
        ['code' => '02', 'hexValue' => '#ff0000', 'name' => 'red'],
        ['code' => '03', 'hexValue' => '#00e000', 'name' => 'green'],
        ['code' => '04', 'hexValue' => '#d0d000', 'name' => 'yellow'],
        ['code' => '05', 'hexValue' => '#ff8000', 'name' => 'orange'],
        ['code' => '06', 'hexValue' => '#00e0e0', 'name' => 'cyan'],
        ['code' => '07', 'hexValue' => '#ff00ff', 'name' => 'magenta'],
        ['code' => '08', 'hexValue' => '#b4b4b4', 'name' => 'light_gray'],
        ['code' => '09', 'hexValue' => '#0000a0', 'name' => 'dark_blue'],
        ['code' => '10', 'hexValue' => '#a00000', 'name' => 'dark_red'],
        ['code' => '11', 'hexValue' => '#00a000', 'name' => 'dark_green'],
        ['code' => '12', 'hexValue' => '#a0a000', 'name' => 'olive'],
        ['code' => '13', 'hexValue' => '#c08000', 'name' => 'brown'],
        ['code' => '14', 'hexValue' => '#00a0ff', 'name' => 'sky_blue'],
        ['code' => '15', 'hexValue' => '#a000a0', 'name' => 'purple'],
        ['code' => '16', 'hexValue' => '#808080', 'name' => 'gray'],
        ['code' => '17', 'hexValue' => '#7d87b9', 'name' => 'steel_blue'],
        ['code' => '18', 'hexValue' => '#bb7784', 'name' => 'rose'],
        ['code' => '19', 'hexValue' => '#4a6fe3', 'name' => 'bright_blue'],
        ['code' => '20', 'hexValue' => '#d33f6a', 'name' => 'pink_red'],
        ['code' => '21', 'hexValue' => '#8cd78c', 'name' => 'soft_green'],
        ['code' => '22', 'hexValue' => '#f0b98d', 'name' => 'light_orange'],
        ['code' => '23', 'hexValue' => '#f6c4e1', 'name' => 'light_pink'],
        ['code' => '24', 'hexValue' => '#fa9ed4', 'name' => 'bright_pink'],
        ['code' => '25', 'hexValue' => '#500a78', 'name' => 'violet'],
        ['code' => '26', 'hexValue' => '#b45a00', 'name' => 'dark_brown'],
        ['code' => '27', 'hexValue' => '#004754', 'name' => 'teal'],
        ['code' => '28', 'hexValue' => '#86fa88', 'name' => 'mint_green'],
        ['code' => '29', 'hexValue' => '#ffdb66', 'name' => 'cream'],
        ['code' => 'T1', 'hexValue' => '#f36926', 'name' => 't1'],
        ['code' => 'T2', 'hexValue' => '#0c96d9', 'name' => 't2']
    ];

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Execute in dry-run mode (no database changes)')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force creation without confirmation')
            ->addOption(
                'user-email',
                null,
                InputOption::VALUE_REQUIRED,
                'Create colors only for a specific user (by email)'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $isDryRun = $input->getOption('dry-run');
        $force = $input->getOption('force');
        $userEmail = $input->getOption('user-email');

        if ($isDryRun) {
            $io->note('Running in DRY-RUN mode - no changes will be made to the database');
        }

        // Get users to process
        $userRepository = $this->entityManager->getRepository(User::class);
        $colorRepository = $this->entityManager->getRepository(Color::class);

        if ($userEmail) {
            $users = $userRepository->findBy(['emailAddress' => $userEmail]);
            if (empty($users)) {
                $io->error(sprintf('User with email "%s" not found', $userEmail));
                return Command::FAILURE;
            }
        } else {
            $users = $userRepository->findAll();
        }

        $io->title('Creating Default Colors for Users');
        $io->info(sprintf('Found %d user(s) to process', count($users)));

        // Ask for confirmation if not forced
        if (!$force && !$isDryRun) {
            if (!$io->confirm('Do you want to proceed with creating default colors for these users?', false)) {
                $io->warning('Operation cancelled');
                return Command::SUCCESS;
            }
        }

        $usersProcessed = 0;
        $colorsCreated = 0;
        $usersSkipped = 0;

        $io->progressStart(count($users));

        foreach ($users as $user) {
            $io->progressAdvance();

            // Check if user already has colors
            $existingColors = $colorRepository->findBy(['user' => $user]);
            $existingColorCodes = array_map(fn($color) => $color->getCode(), $existingColors);

            // Find missing colors
            $missingColors = array_filter(
                $this->defaultColors,
                fn($colorData) => !in_array($colorData['code'], $existingColorCodes)
            );

            if (empty($missingColors)) {
                $usersSkipped++;
                continue;
            }

            $usersProcessed++;

            // Create missing colors for this user
            foreach ($missingColors as $colorData) {
                if (!$isDryRun) {
                    $color = new Color();
                    $color->setCode($colorData['code']);
                    $color->setHexValue($colorData['hexValue']);
                    $color->setName($colorData['name']);
                    $color->setUser($user);
                    $color->setIsSystem(true); // Mark as system colors

                    // Set default values for Epilog API fields
                    $color->setIsVector(false); // Default to vector
                    $color->setSpeed(100);
                    $color->setPower(100);
                    $color->setFrequency(5000);
                    $color->setResolution(600);
                    $color->setAirAssist(true);
                    $color->setCycles(1);

                    $this->entityManager->persist($color);
                }

                $colorsCreated++;
            }

            // Flush after each user to avoid memory issues with large datasets
            if (!$isDryRun && $colorsCreated > 0) {
                $this->entityManager->flush();
            }
        }

        $io->progressFinish();

        // Display results
        $io->success('Operation completed successfully!');

        $rows = [
            ['Users processed', $usersProcessed],
            ['Users skipped (already have all colors)', $usersSkipped],
            ['Colors created', $colorsCreated],
            ['Average colors per user', $usersProcessed > 0 ? round($colorsCreated / $usersProcessed, 2) : 0],
        ];

        $io->table(['Metric', 'Value'], $rows);

        if ($isDryRun) {
            $io->warning('This was a DRY-RUN. No changes were made to the database.');
            $io->info('Run the command without --dry-run to apply the changes.');
        }

        // Show example usage
        if (!$userEmail) {
            $io->section('Useful command options:');
            $io->listing([
                '--dry-run : Preview what would be done without making changes',
                '--force : Skip confirmation prompt',
                '--user-email=user@example.com : Process only a specific user',
            ]);
        }

        return Command::SUCCESS;
    }
}
