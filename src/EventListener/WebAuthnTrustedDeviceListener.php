<?php

namespace App\EventListener;

use Scheb\TwoFactorBundle\Security\TwoFactor\Trusted\TrustedDeviceManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class WebAuthnTrustedDeviceListener implements EventSubscriberInterface
{
    public function __construct(
        private RequestStack $requestStack,
        private TokenStorageInterface $tokenStorage,
        private TrustedDeviceManagerInterface $trustedDeviceManager
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => 'onKernelResponse',
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $session = $request->getSession();

        // Check if we need to set the trusted device cookie for WebAuthn
        if (!$session->has('webauthn_trust_device')) {
            return;
        }

        $session->remove('webauthn_trust_device');

        // Get the current user
        $token = $this->tokenStorage->getToken();
        if (!$token || !$token->getUser()) {
            return;
        }

        $user = $token->getUser();

        // Use the scheb/2fa-trusted-device service to set the trusted device
        if ($this->trustedDeviceManager->canSetTrustedDevice($user, $request, 'main')) {
            $this->trustedDeviceManager->addTrustedDevice($user, 'main');
        }
    }
}
