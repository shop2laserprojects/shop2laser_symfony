<?php

namespace App\Command;

use App\Entity\OrderImportCredential;
use App\Repository\OrderImportCredentialRepository;
use App\Repository\UserRepository;
use App\Service\EncryptionService;
use App\Service\UuidService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:order-import-credential:manage',
    description: 'Manage Order Import Credentials (WebDAV/FTP)'
)]
class ManageOrderImportCredentialCommand extends Command
{
    public function __construct(
        private OrderImportCredentialRepository $credentialRepository,
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private EncryptionService $encryptionService,
        private UuidService $uuidService
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Order Import Credential Management');

        $helper = $this->getHelper('question');
        $question = new ChoiceQuestion(
            'Was möchten Sie tun?',
            ['Neue Credential erstellen', 'Bestehende Credentials anzeigen', 'Credential löschen', 'Beenden'],
            0
        );
        $action = $helper->ask($input, $output, $question);

        return match ($action) {
            'Neue Credential erstellen' => $this->createCredential($input, $output, $io),
            'Bestehende Credentials anzeigen' => $this->listCredentials($output, $io),
            'Credential löschen' => $this->deleteCredential($input, $output, $io),
            default => Command::SUCCESS,
        };
    }

    private function createCredential(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Neue Order Import Credential erstellen');

        $helper = $this->getHelper('question');

        // User auswählen
        $users = $this->userRepository->findAll();
        if (empty($users)) {
            $io->error('Keine User in der Datenbank gefunden!');
            return Command::FAILURE;
        }

        $userChoices = [];
        foreach ($users as $user) {
            $userChoices[] = $user->getEmailAddress() . ' (' . $user->getUuid() . ')';
        }

        $userQuestion = new ChoiceQuestion('Für welchen User?', $userChoices);
        $selectedUserStr = $helper->ask($input, $output, $userQuestion);

        preg_match('/\(([^)]+)\)/', $selectedUserStr, $matches);
        if (!isset($matches[1])) {
            $io->error('Konnte User UUID nicht extrahieren!');
            return Command::FAILURE;
        }
        $selectedUserId = $matches[1];
        $user = $this->userRepository->find($selectedUserId);

        // Name
        $nameQuestion = new Question('Name der Credential (z.B. \"Amazon Lieferant XY\"): ');
        $nameQuestion->setValidator(function ($answer) {
            if (empty(trim($answer))) {
                throw new \RuntimeException('Name darf nicht leer sein');
            }
            return $answer;
        });
        $name = $helper->ask($input, $output, $nameQuestion);

        // Type
        $typeQuestion = new ChoiceQuestion('Typ:', ['ftps', 'webdav'], 0);
        $type = $helper->ask($input, $output, $typeQuestion);

        // Server
        $serverLabel = 'Server (z.B. ftp.example.com oder https://webdav.example.com):';
        $serverQuestion = new Question($serverLabel);
        $serverQuestion->setValidator(function ($answer) {
            if (empty(trim($answer))) {
                throw new \RuntimeException('Server darf nicht leer sein');
            }
            return $answer;
        });
        $server = $helper->ask($input, $output, $serverQuestion);

        // Username
        $usernameLabel = 'Username: ';
        $usernameQuestion = new Question($usernameLabel);
        $usernameQuestion->setValidator(function ($answer) {
            if (empty(trim($answer))) {
                throw new \RuntimeException('Username darf nicht leer sein');
            }
            return $answer;
        });
        $username = $helper->ask($input, $output, $usernameQuestion);

        // Password
        $passwordLabel = 'Password: ';
        $passwordQuestion = new Question($passwordLabel);
        $passwordQuestion->setHidden(true);
        $passwordQuestion->setValidator(function ($answer) {
            if (empty($answer)) {
                throw new \RuntimeException('Password darf nicht leer sein');
            }
            return $answer;
        });
        $password = $helper->ask($input, $output, $passwordQuestion);

        $importPath = null;
        $processedPath = null;
        $failedPath = null;
        $config = [];

        // Import Path
        $importPathQuestion = new Question('Import Path (z.B. /incoming): ', '/incoming');
        $importPath = $helper->ask($input, $output, $importPathQuestion);

        // Processed Path
        $processedPathQuestion = new Question('Processed Path (z.B. /processed): ', '/processed');
        $processedPath = $helper->ask($input, $output, $processedPathQuestion);

        // Failed Path
        $failedPathQuestion = new Question('Failed Path (z.B. /failed): ', '/failed');
        $failedPath = $helper->ask($input, $output, $failedPathQuestion);

        // Notify Emails
        $emailsQuestion = new Question(
            'Benachrichtigungs-Emails (kommagetrennt): ',
            'notify@example.com'
        );
        $emailsStr = $helper->ask($input, $output, $emailsQuestion);
        $notifyEmails = array_map('trim', explode(',', $emailsStr));

        // Polling Interval
        $intervalQuestion = new Question('Polling Interval (Minuten): ', '5');
        $pollingInterval = (int)$helper->ask($input, $output, $intervalQuestion);

        // Is Active
        $activeQuestion = new ChoiceQuestion('Aktiv?', ['Ja', 'Nein'], 0);
        $isActiveStr = $helper->ask($input, $output, $activeQuestion);
        $isActive = ($isActiveStr === 'Ja');

        // Create Credential
        $credential = new OrderImportCredential();
        $credential->setUuid($this->uuidService->generateUuid());
        $credential->setUser($user);
        $credential->setName($name);
        $credential->setType($type);
        $credential->setServer($server);
        $credential->setUsername($username);

        // Encrypt password
        $encryptedPassword = $this->encryptionService->encrypt($password);
        $credential->setEncryptedPassword($encryptedPassword);

        $credential->setImportPath($importPath);
        $credential->setProcessedPath($processedPath);
        $credential->setFailedPath($failedPath);
        $credential->setConfig($config);
        $credential->setNotifyEmails($notifyEmails);
        $credential->setPollingInterval($pollingInterval);
        $credential->setIsActive($isActive);

        $this->entityManager->persist($credential);
        $this->entityManager->flush();

        $io->success('Order Import Credential erfolgreich erstellt!');
        $io->table(
            ['Feld', 'Wert'],
            [
                ['UUID', $credential->getUuid()],
                ['User', $user->getEmailAddress()],
                ['Name', $name],
                ['Type', $type],
                ['Server', $server],
                ['Aktiv', $isActive ? 'Ja' : 'Nein'],
            ]
        );

        return Command::SUCCESS;
    }

    private function listCredentials(OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Bestehende Order Import Credentials');

        $credentials = $this->credentialRepository->findAll();

        if (empty($credentials)) {
            $io->info('Keine Credentials vorhanden.');
            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($credentials as $credential) {
            $rows[] = [
                $credential->getUuid(),
                $credential->getUser()->getEmailAddress(),
                $credential->getName(),
                $credential->getType(),
                $credential->getServer(),
                $credential->isActive() ? 'Ja' : 'Nein',
            ];
        }

        $io->table(
            ['UUID', 'User', 'Name', 'Type', 'Server', 'Aktiv'],
            $rows
        );

        return Command::SUCCESS;
    }

    private function deleteCredential(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Order Import Credential löschen');

        $credentials = $this->credentialRepository->findAll();

        if (empty($credentials)) {
            $io->info('Keine Credentials vorhanden.');
            return Command::SUCCESS;
        }

        $choices = [];
        foreach ($credentials as $credential) {
            $choices[] = sprintf(
                '%s - %s (%s)',
                $credential->getName(),
                $credential->getUser()->getEmailAddress(),
                $credential->getUuid()
            );
        }

        $helper = $this->getHelper('question');
        $question = new ChoiceQuestion('Welche Credential soll gelöscht werden?', $choices);
        $selected = $helper->ask($input, $output, $question);

        // Extract UUID
        preg_match('/\(([^)]+)\)/', $selected, $matches);
        $uuid = $matches[1];

        $credential = $this->credentialRepository->find($uuid);
        if (!$credential) {
            $io->error('Credential nicht gefunden!');
            return Command::FAILURE;
        }

        $confirmQuestion = new ChoiceQuestion(
            'Wirklich löschen?',
            ['Ja', 'Nein'],
            1
        );
        $confirm = $helper->ask($input, $output, $confirmQuestion);

        if ($confirm === 'Ja') {
            $this->entityManager->remove($credential);
            $this->entityManager->flush();
            $io->success('Credential erfolgreich gelöscht!');
        } else {
            $io->info('Abgebrochen.');
        }

        return Command::SUCCESS;
    }
}
