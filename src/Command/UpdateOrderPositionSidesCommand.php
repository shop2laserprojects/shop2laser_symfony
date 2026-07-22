<?php

namespace App\Command;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:update-order-position-sides',
    description: 'Update the sides field for existing OrderPositions based on their elements',
)]
class UpdateOrderPositionSidesCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('batch-size', null, InputOption::VALUE_REQUIRED,
                'Number of OrderPositions to process in each batch', 100)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Run without making any changes to the database');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $batchSize = (int)$input->getOption('batch-size');
        $dryRun = $input->getOption('dry-run');

        $io->title('Updating OrderPosition sides field');

        // Get total count of OrderPositions
        $totalCount = $this->entityManager->createQuery('SELECT COUNT(op) FROM App\Entity\OrderPosition op')
            ->getSingleScalarResult();

        $io->info(sprintf('Found %d OrderPositions to process', $totalCount));

        if ($dryRun) {
            $io->warning('Dry run mode enabled - no changes will be made to the database');
        }

        // Process in batches
        $offset = 0;
        $updatedCount = 0;
        $unchangedCount = 0;

        $io->progressStart($totalCount);

        while ($offset < $totalCount) {
            $orderPositions = $this->entityManager->createQuery('SELECT op FROM App\Entity\OrderPosition op')
                ->setMaxResults($batchSize)
                ->setFirstResult($offset)
                ->getResult();

            foreach ($orderPositions as $orderPosition) {
                $elements = $orderPosition->getElements();
                $uniqueSides = [];

                foreach ($elements as $element) {
                    $side = $element['side'] ?? 1;
                    $uniqueSides[$side] = true;
                }

                $sidesCount = count($uniqueSides) ?: 1;

                if ($orderPosition->getSides() !== $sidesCount) {
                    if (!$dryRun) {
                        $orderPosition->setSides($sidesCount);
                        $this->entityManager->persist($orderPosition);
                    }
                    $updatedCount++;
                } else {
                    $unchangedCount++;
                }

                $io->progressAdvance();
            }

            if (!$dryRun) {
                $this->entityManager->flush();
                $this->entityManager->clear();
            }

            $offset += $batchSize;
        }

        $io->progressFinish();

        $io->table(
            ['Status', 'Count'],
            [
                ['Updated', $updatedCount],
                ['Unchanged', $unchangedCount],
                ['Total', $totalCount]
            ]
        );

        if ($dryRun) {
            $io->success('Dry run completed successfully');
        } else {
            $io->success(sprintf('Successfully updated %d OrderPositions', $updatedCount));
        }

        return Command::SUCCESS;
    }
}
