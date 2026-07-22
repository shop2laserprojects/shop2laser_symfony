<?php

namespace App\EventListener;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class WebAuthnTwoFactorListener implements EventSubscriberInterface
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private RouterInterface $router
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', 0],
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $session = $request->getSession();

        // Check if we're in a 2FA flow and WebAuthn was completed
        if ($session->has('2fa_completed') && $session->get('2fa_completed') === true) {
            $token = $this->tokenStorage->getToken();

            if ($token && $token->getUser() instanceof User) {
                // Clear the 2FA completion flag
                $session->remove('2fa_completed');

                // Check if we're still on the 2FA page or WebAuthn verify
                $currentRoute = $request->attributes->get('_route');
                if ($currentRoute === '2fa_login' || $currentRoute === 'app_2fa_webauthn_verify') {
                    // Redirect to the intended destination
                    $targetUrl = $session->get('_security.main.target_path', $this->router->generate('app_task_index'));
                    $session->remove('_security.main.target_path');

                    $response = new RedirectResponse($targetUrl);
                    $event->setResponse($response);
                }
            }
        }
    }
}
