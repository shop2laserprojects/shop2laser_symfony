<?php

namespace App\EventSubscriber;

use App\Entity\Color;
use App\Event\UserRegisteredEvent;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class UserRegistrationSubscriber implements EventSubscriberInterface
{
    private EntityManagerInterface $entityManager;
    private LoggerInterface $logger;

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

    public function __construct(EntityManagerInterface $entityManager, LoggerInterface $logger)
    {
        $this->entityManager = $entityManager;
        $this->logger = $logger;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            UserRegisteredEvent::NAME => 'onUserRegistered',
        ];
    }

    public function onUserRegistered(UserRegisteredEvent $event): void
    {
        $user = $event->getUser();

        try {
            $this->logger->info('Creating default colors for new user', [
                'user_id' => $user->getUuid(),
                'email' => $user->getEmailAddress()
            ]);

            // Check if user already has colors (should not happen for new users)
            $existingColors = $this->entityManager->getRepository(Color::class)->count(['user' => $user]);

            if ($existingColors > 0) {
                $this->logger->info('User already has colors, skipping creation', [
                    'user_id' => $user->getUuid(),
                    'existing_count' => $existingColors
                ]);
                return;
            }

            // Create default colors for the user
            foreach ($this->defaultColors as $colorData) {
                $color = new Color();
                $color->setCode($colorData['code']);
                $color->setHexValue($colorData['hexValue']);
                $color->setName($colorData['name']);
                $color->setUser($user);
                $color->setIsSystem(true); // Mark as system colors so they can't be deleted

                // Set default values based on what exists in the entity
                // These fields will be set if they exist in the Color entity
                if (method_exists($color, 'setSpeed')) {
                    $color->setSpeed(100);
                }
                if (method_exists($color, 'setPower')) {
                    $color->setPower(100);
                }
                if (method_exists($color, 'setFrequency')) {
                    $color->setFrequency(5000);
                }
                if (method_exists($color, 'setResolution')) {
                    $color->setResolution(600);
                }
                if (method_exists($color, 'setAirAssist')) {
                    $color->setAirAssist(true);
                }
                if (method_exists($color, 'setCycles')) {
                    $color->setCycles(1);
                }

                $this->entityManager->persist($color);
            }

            $this->entityManager->flush();

            $this->logger->info('Successfully created default colors for user', [
                'user_id' => $user->getUuid(),
                'colors_created' => count($this->defaultColors)
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Failed to create default colors for user', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Don't throw the exception to avoid breaking the registration process
            // The user can still create colors manually
        }
    }
}
