<?php

namespace App\EventListener;

use App\Event\UserRegisteredEvent;
use App\Message\CreateDemoDataMessage;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;

class DemoDataCreationListener implements EventSubscriberInterface
{
    private MessageBusInterface $messageBus;
    private LoggerInterface $logger;

    public function __construct(
        MessageBusInterface $messageBus,
        LoggerInterface $logger
    ) {
        $this->messageBus = $messageBus;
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

        // Only create demo data for demo accounts
        if (!$user->isDemoAccount()) {
            return;
        }

        try {
            $this->logger->info('Dispatching demo data creation message for user', [
                'user_id' => $user->getUuid(),
                'email' => $user->getEmailAddress()
            ]);

            // Dispatch message for asynchronous demo data creation
            $message = new CreateDemoDataMessage($user->getUuid());
            $this->messageBus->dispatch($message);

            $this->logger->info('Demo data creation message dispatched successfully', [
                'user_id' => $user->getUuid()
            ]);
        } catch (Exception $e) {
            $this->logger->error('Failed to dispatch demo data creation message', [
                'user_id' => $user->getUuid(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            // Don't throw the exception to avoid breaking the registration process
            // The user can still use the system without demo data
        }
    }
}
