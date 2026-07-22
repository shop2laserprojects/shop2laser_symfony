<?php

namespace App\Command;

use App\Config\ApiServices;
use App\Entity\ApiCredential;
use App\Repository\ApiCredentialRepository;
use App\Repository\UserRepository;
use App\Service\EncryptionService;
use App\Service\UuidService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:api-credential:manage',
    description: 'Manage API Credentials (Amazon, Etsy, Shopify, etc.)'
)]
class ManageApiCredentialCommand extends Command
{
    public function __construct(
        private ApiCredentialRepository $credentialRepository,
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

        $io->title('API Credential Management');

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
        $io->section('Neue API Credential erstellen');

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

        // Service auswählen
        $allServices = ApiServices::getAll();
        $serviceNames = array_keys($allServices);
        
        $serviceQuestion = new ChoiceQuestion('Welcher Service?', $serviceNames);
        $service = $helper->ask($input, $output, $serviceQuestion);

        // Check if credential already exists
        $existingCredential = $this->credentialRepository->findOneBy([
            'user' => $user,
            'service' => $service
        ]);

        if ($existingCredential) {
            $overwriteQuestion = new ChoiceQuestion(
                'Es existiert bereits eine Credential für diesen Service. Überschreiben?',
                ['Ja', 'Nein'],
                1
            );
            $overwrite = $helper->ask($input, $output, $overwriteQuestion);
            
            if ($overwrite === 'Nein') {
                $io->info('Abgebrochen.');
                return Command::SUCCESS;
            }
            
            $credential = $existingCredential;
        } else {
            $credential = new ApiCredential();
            $credential->setUuid($this->uuidService->generateUuid());
            $credential->setUser($user);
            $credential->setService($service);
        }

        // Get service configuration
        $serviceConfig = $allServices[$service];
        $fields = $serviceConfig['fields'];

        $username = null;
        $password = null;
        $additionalParams = $credential->getAdditionalParams() ?? [];

        // Process each field
        foreach ($fields as $fieldName => $fieldConfig) {
            $label = $fieldConfig['label'] ?? ucfirst($fieldName);
            $required = $fieldConfig['required'] ?? false;
            $type = $fieldConfig['type'] ?? 'text';

            // Skip hidden fields
            if ($type === 'hidden') {
                continue;
            }

            $questionText = sprintf('%s%s: ', $label, $required ? ' (erforderlich)' : ' (optional)');
            $fieldQuestion = new Question($questionText);

            if ($type === 'password') {
                $fieldQuestion->setHidden(true);
            }

            if ($required) {
                $fieldQuestion->setValidator(function ($answer) use ($label) {
                    if (empty(trim($answer))) {
                        throw new \RuntimeException(sprintf('%s darf nicht leer sein', $label));
                    }
                    return $answer;
                });
            }

            $value = $helper->ask($input, $output, $fieldQuestion);

            if ($fieldName === 'username') {
                $username = $value;
            } elseif ($fieldName === 'password' || $type === 'password') {
                if (!empty($value)) {
                    $password = $value;
                }
            } else {
                if (!empty($value)) {
                    $additionalParams[$fieldName] = $value;
                }
            }
        }

        // Special handling for Shopify - use URL as username if username field was hidden
        if ($service === 'shopify' && isset($additionalParams['url']) && empty($username)) {
            $username = $additionalParams['url'];
        }

        // Set credential data
        if ($username !== null) {
            $credential->setUsername($username);
        }

        if ($password !== null) {
            $credential->setPassword($password);
        }

        $credential->setAdditionalParams($additionalParams);

        if (!$existingCredential) {
            $credential->setCtime(new DateTime());
        }
        $credential->setMtime(new DateTime());

        $this->entityManager->persist($credential);
        $this->entityManager->flush();

        $io->success('API Credential erfolgreich ' . ($existingCredential ? 'aktualisiert' : 'erstellt') . '!');
        
        $tableData = [
            ['UUID', $credential->getUuid()],
            ['User', $user->getEmailAddress()],
            ['Service', $service],
            ['Username', $credential->getUsername()],
        ];

        if (!empty($additionalParams)) {
            $tableData[] = ['Zusätzliche Parameter', json_encode($additionalParams, JSON_PRETTY_PRINT)];
        }

        $io->table(['Feld', 'Wert'], $tableData);

        return Command::SUCCESS;
    }

    private function listCredentials(OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('Bestehende API Credentials');

        $credentials = $this->credentialRepository->findAll();

        if (empty($credentials)) {
            $io->info('Keine API Credentials vorhanden.');
            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($credentials as $credential) {
            $additionalParams = $credential->getAdditionalParams();
            $extraInfo = '';
            
            if (!empty($additionalParams)) {
                if (isset($additionalParams['url'])) {
                    $extraInfo = $additionalParams['url'];
                } elseif (isset($additionalParams['shop_name'])) {
                    $extraInfo = $additionalParams['shop_name'];
                }
            }

            $rows[] = [
                $credential->getUuid(),
                $credential->getUser()->getEmailAddress(),
                $credential->getService(),
                $credential->getUsername(),
                $extraInfo,
            ];
        }

        $io->table(
            ['UUID', 'User', 'Service', 'Username', 'Extra Info'],
            $rows
        );

        return Command::SUCCESS;
    }

    private function deleteCredential(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $io->section('API Credential löschen');

        $credentials = $this->credentialRepository->findAll();

        if (empty($credentials)) {
            $io->info('Keine API Credentials vorhanden.');
            return Command::SUCCESS;
        }

        $choices = [];
        foreach ($credentials as $credential) {
            $choices[] = sprintf(
                '%s - %s - %s (%s)',
                $credential->getService(),
                $credential->getUsername(),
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
            $io->success('API Credential erfolgreich gelöscht!');
        } else {
            $io->info('Abgebrochen.');
        }

        return Command::SUCCESS;
    }
}
