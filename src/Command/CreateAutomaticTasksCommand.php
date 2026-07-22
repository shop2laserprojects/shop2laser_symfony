<?php

namespace App\Command;

use App\Config\OrderStatuses;
use App\Entity\OrderPosition;
use App\Entity\User;
use App\Repository\GridRepository;
use App\Repository\OrderPositionRepository;
use App\Repository\UserRepository;
use App\Service\TaskService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[AsCommand(
    name: 'app:create-automatic-tasks',
    description: 'Erstellt automatisch Tasks für offene Bestellungen',
)]
#[Autowire(service: 'monolog.logger.automatic_tasks', lazy: true)]
class CreateAutomaticTasksCommand extends Command
{
    private EntityManagerInterface $entityManager;
    private OrderPositionRepository $orderPositionRepository;
    private GridRepository $gridRepository;
    private UserRepository $userRepository;
    private TaskService $taskService;
    private LoggerInterface $logger;
    private TranslatorInterface $translator;

    public function __construct(
        EntityManagerInterface $entityManager,
        OrderPositionRepository $orderPositionRepository,
        GridRepository $gridRepository,
        UserRepository $userRepository,
        TaskService $taskService,
        LoggerInterface $logger,
        TranslatorInterface $translator
    ) {
        parent::__construct();
        $this->entityManager = $entityManager;
        $this->orderPositionRepository = $orderPositionRepository;
        $this->gridRepository = $gridRepository;
        $this->userRepository = $userRepository;
        $this->taskService = $taskService;
        $this->logger = $logger;
        $this->translator = $translator;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger->info('=== AUTOMATISCHE TASK-ERSTELLUNG ===');

        // Finde alle Benutzer mit offenen Bestellungen
        $users = $this->findUsersWithOpenOrders();

        if (count($users) === 0) {
            $this->logger->info('[OK] Keine Benutzer mit offenen Bestellungen gefunden.');
            return Command::SUCCESS;
        }

        $this->logger->info(sprintf('Gefunden: %d Benutzer mit offenen Bestellungen', count($users)));

        $totalCreatedTasks = 0;
        $skippedUsers = 0;

        // Verarbeite jeden Benutzer
        foreach ($users as $user) {
            // Prüfe, ob der Benutzer einen aktiven Hot Folder eingerichtet hat
            if (!$user->hasActiveFileTransfer()) {
                $this->logger->info(sprintf(
                    '[ÜBERSPRUNGEN] Benutzer %s hat keinen aktiven Hot Folder eingerichtet.',
                    $user->getEmailAddress()
                ));
                $skippedUsers++;
                continue;
            }

            $this->logger->info(sprintf('--- Verarbeite Benutzer: %s ---', $user->getEmailAddress()));

            // Setze die Locale des Benutzers für die Übersetzungen
            $userLocale = $user->getLocale() ?: 'de';
            $this->logger->info(sprintf('Setze Locale auf: %s', $userLocale));

            // Setze die Locale für den Translator
            if ($this->translator instanceof LocaleAwareInterface) {
                $this->translator->setLocale($userLocale);
            }

            // Finde offene Bestellpositionen für diesen Benutzer
            $openOrderPositions = $this->findOpenOrderPositions($user);

            if (count($openOrderPositions) === 0) {
                $this->logger->info('Keine offenen Bestellpositionen für diesen Benutzer.');
                continue;
            }

            $this->logger->info(sprintf('Gefunden: %d offene Bestellpositionen', count($openOrderPositions)));

            $this->logger->info(
                sprintf(
                    'Nach Stornierungsprüfung: %d Bestellpositionen verbleiben',
                    count($openOrderPositions)
                )
            );

            // Gruppiere Bestellpositionen nach Grid
            $groupedPositions = $this->groupOrderPositionsByGrid($openOrderPositions);

            if (empty($groupedPositions)) {
                $this->logger->warning('Keine passenden Grids für die offenen Bestellpositionen gefunden.');
                continue;
            }

            // Erstelle Tasks für jede Gruppe
            $this->logger->info('--- Erstelle Tasks... ---');
            $createdTasks = [];

            foreach ($groupedPositions as $gridGroup => $positions) {
                // Extrahiere die Basis-Grid-ID (ohne Suffix)
                $baseGridId = preg_replace('/_\d+$/', '', $gridGroup);

                $grid = $this->gridRepository->find($baseGridId);
                if (!$grid) {
                    $this->logger->warning(sprintf('Grid mit ID %s nicht gefunden, überspringe...', $baseGridId));
                    continue;
                }

                // Verwende TaskService für einheitliche Task-Erstellung
                $tasks = $this->taskService->createTasksWithAutoSplit($user, $grid, $positions);
                $createdTasks = array_merge($createdTasks, $tasks);

                $this->logger->info(sprintf(
                    '%d Task(s) erstellt für Grid "%s" mit %d Bestellpositionen',
                    count($tasks),
                    $grid->getName(),
                    count($positions)
                ));
            }

            $totalCreatedTasks += count($createdTasks);
            $this->logger->info(sprintf('[OK] %d Tasks erstellt für Benutzer %s', count($createdTasks),
                $user->getEmailAddress()));
        }

        if ($skippedUsers > 0) {
            $this->logger->info(sprintf(
                '[INFO] %d Benutzer übersprungen (kein aktiver Hot Folder)',
                $skippedUsers
            ));
        }

        $this->logger->info(sprintf('[FERTIG] Insgesamt %d Tasks erstellt', $totalCreatedTasks));
        return Command::SUCCESS;
    }

    /**
     * Findet alle Benutzer mit offenen Bestellungen
     */
    private function findUsersWithOpenOrders(): array
    {
        $qb = $this->userRepository->createQueryBuilder('u')
            ->join('u.orders', 'o')
            ->where('o.status = :status')
            ->setParameter('status', OrderStatuses::ToProcess)
            ->distinct();

        return $qb->getQuery()->getResult();
    }

    /**
     * Findet alle offenen Bestellpositionen für einen Benutzer
     */
    private function findOpenOrderPositions(User $user): array
    {
        $qb = $this->orderPositionRepository->createQueryBuilder('op')
            ->join('op.order_id', 'o')
            ->join('op.product_id', 'p')
            ->where('o.status = :status')
            ->andWhere('o.User = :user')
            ->andWhere('op.task_id IS NULL')
            ->setParameter('status', OrderStatuses::ToProcess)
            ->setParameter('user', $user);

        return $qb->getQuery()->getResult();
    }

    /**
     * Gruppiert Bestellpositionen nach Grid und Benutzer
     * Berücksichtigt die maximale Kapazität des Grids (columns_max * rows_max)
     *
     * @param OrderPosition[] $orderPositions
     * @return array Gruppierte Bestellpositionen
     */
    private function groupOrderPositionsByGrid(array $orderPositions): array
    {
        $grouped = [];
        $positionCounts = []; // Zählt die Positionen pro Grid
        $gridInstances = []; // Speichert Grid-Instanzen für späteren Zugriff

        foreach ($orderPositions as $position) {
            $product = $position->getProductId();

            if (!$product) {
                continue;
            }

            $grids = $product->getGrids();

            if ($grids->isEmpty()) {
                continue;
            }

            $grid = $grids->first();
            $gridId = $grid->getUuid();

            // Grid-Instanz speichern
            if (!isset($gridInstances[$gridId])) {
                $gridInstances[$gridId] = $grid;
            }

            // Basisgruppen-ID (ohne Suffix)
            $baseGridId = $gridId;

            // Neue Task-Gruppe erstellen, wenn noch keine existiert
            if (!isset($grouped[$gridId])) {
                $grouped[$gridId] = [];
                $positionCounts[$gridId] = 0;
            }

            // Maximale Kapazität des Grids berechnen
            $maxPositions = $grid->getColumnsMax() * $grid->getRowsMax();

            // Wenn die aktuelle Gruppe voll ist, erstelle eine neue Gruppe
            if ($positionCounts[$gridId] >= $maxPositions) {
                // Finde die nächste verfügbare Gruppen-ID für dieses Grid
                $suffix = 1;
                do {
                    $newGroupId = $baseGridId . '_' . $suffix;
                    $suffix++;
                } while (isset($grouped[$newGroupId]));

                $grouped[$newGroupId] = [];
                $positionCounts[$newGroupId] = 0;
                $gridInstances[$newGroupId] = $grid; // Gleiche Grid-Instanz für die neue Gruppe
                $gridId = $newGroupId;
            }

            // Position zur Gruppe hinzufügen
            $grouped[$gridId][] = $position;
            $positionCounts[$gridId]++;
        }

        return $grouped;
    }
}
