<?php

namespace App\EventListener;

use App\Entity\User;
use App\Service\SecurityLevelService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[AsEventListener(event: LoginSuccessEvent::class)]
class TwoFactorAuthenticationListener
{
    public function __construct(
        private SecurityLevelService $securityLevelService,
        private RequestStack $requestStack
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();

        if (!$user instanceof User) {
            return;
        }

        $request = $this->requestStack->getCurrentRequest();
        if (!$request) {
            return;
        }

        // This event is fired after successful authentication (including 2FA if required)
        $session = $request->getSession();

        // Handle trusted devices for users with 2FA
        if ($user->isTwoFactorEnabled()) {
            // Check if we should trust this device after successful 2FA
            $shouldTrustDevice = false;

            // Check if user explicitly requested to trust device via checkbox
            if ($request->request->get('_trust_device') === '1') {
                $shouldTrustDevice = true;
            } // Or if it was set in session from AuthenticationSuccessHandler
            elseif ($session->get('_trust_device_after_2fa', false)) {
                $shouldTrustDevice = true;
            }
            // Note: We removed the automatic trusted device creation
            // Users must explicitly choose to trust their device via checkbox

            if ($shouldTrustDevice) {
                // Trust the device
                $this->securityLevelService->trustDevice($user, $request);

                // Remove the flag from session
                $session->remove('_trust_device_after_2fa');
            }
        } else {
            // For users without 2FA, we don't automatically create trusted devices
            // Users must explicitly enable 2FA and choose to trust devices
            // This ensures users have full control over their security settings
        }

        // Set session timeout based on security level
        $sessionTimeout = $this->securityLevelService->getSessionTimeout($user);
        $session->set('_security_level_timeout', time() + $sessionTimeout);

        // Configure session lifetime (only if session is not active)
        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.gc_maxlifetime', (string)$sessionTimeout);
        }
    }
}
