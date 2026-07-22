<?php

namespace App\Security;

use App\Entity\User;
use App\Service\SecurityLevelService;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\DefaultAuthenticationSuccessHandler;
use Symfony\Component\Security\Http\HttpUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;

class AuthenticationSuccessHandler extends DefaultAuthenticationSuccessHandler
{
    use TargetPathTrait;

    public function __construct(
        HttpUtils $httpUtils,
        private TranslatorInterface $translator,
        private SecurityLevelService $securityLevelService,
        array $options = []
    ) {
        parent::__construct($httpUtils, $options);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        /** @var User $user */
        $user = $token->getUser();

        if (!$user instanceof User) {
            return parent::onAuthenticationSuccess($request, $token);
        }

        // Set locale preference
        if ($user->getLocale()) {
            $locale = $user->getLocale();

            if ($request->hasSession()) {
                $request->getSession()->set('_locale', $locale);
            }

            $request->setLocale($locale);
            $request->attributes->set('_locale', $locale);
        }

        // Check if 2FA is required based on security level and trusted devices
        if ($user->isTwoFactorEnabled() && $this->securityLevelService->requires2FA($user, $request)) {
            // User will be redirected to 2FA form by the security system
            // We don't automatically set _trust_device_after_2fa anymore
            // Users must explicitly choose via checkbox

            // Don't redirect here - let the 2FA system handle it
            // The LoginSuccessEvent will be fired after successful 2FA
            return parent::onAuthenticationSuccess($request, $token);
        }

        // For users without 2FA, we don't automatically create trusted devices
        // Users must explicitly enable 2FA and choose to trust devices
        // This ensures users have full control over their security settings

        // Set session timeout based on security level
        $sessionTimeout = $this->securityLevelService->getSessionTimeout($user);
        if ($request->hasSession()) {
            $session = $request->getSession();
            $session->set('_security_level_timeout', time() + $sessionTimeout);

            // Configure session lifetime (only if session is not active)
            if (session_status() !== PHP_SESSION_ACTIVE) {
                ini_set('session.gc_maxlifetime', (string)$sessionTimeout);
            }
        }

        // Get the target path if it exists
        if ($targetPath = $this->getTargetPath($request->getSession(), 'main')) {
            $response = new RedirectResponse($targetPath);
        } else {
            // Otherwise redirect to the task index page with status=toProcess
            $taskIndexUrl = $this->httpUtils->generateUri($request, 'app_task_index');
            $taskIndexUrlWithStatus = $taskIndexUrl . '?status=toProcess';
            $response = new RedirectResponse($taskIndexUrlWithStatus);
        }

        // Add the locale cookie if needed
        if ($user->getLocale()) {
            $cookie = new Cookie(
                'locale',
                $user->getLocale(),
                time() + 365 * 24 * 60 * 60,
                '/',
                null,
                false,
                false,
                false,
                'lax'
            );
            $response->headers->setCookie($cookie);
        }

        return $response;
    }
}
