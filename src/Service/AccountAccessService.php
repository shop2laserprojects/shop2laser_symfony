<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AccountAccessService
{
    public function __construct(
        private Security $security,
        private RouterInterface $router,
        private RequestStack $requestStack,
        private TranslatorInterface $translator
    ) {
    }

    /**
     * Prüft ob der aktuelle User Zugriff auf Features hat
     */
    public function canAccessFeatures(): bool
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return false;
        }

        return $user->canUseFeatures();
    }

    /**
     * Prüft ob der Account aktiv ist
     */
    public function isAccountActive(): bool
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return false;
        }

        return $user->isAccountActive();
    }

    /**
     * Prüft ob der Account deaktiviert ist
     */
    public function isAccountDeactivated(): bool
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return false;
        }

        return $user->isDeactivated();
    }

    /**
     * Erstellt eine Redirect-Response für deaktivierte Accounts
     */
    public function createDeactivatedAccountRedirect(): RedirectResponse
    {
        $session = $this->requestStack->getSession();
        $session->getFlashBag()->add('error',
            $this->translator->trans('profile.account_deactivated_access_denied', [], 'profile'));

        return new RedirectResponse($this->router->generate('app_profile_index'));
    }

    /**
     * Erstellt eine Redirect-Response für fehlende Subscription
     */
    public function createNoSubscriptionRedirect(): RedirectResponse
    {
        $session = $this->requestStack->getSession();
        $session->getFlashBag()->add('error', $this->translator->trans('profile.subscription_required', [], 'profile'));

        return new RedirectResponse($this->router->generate('app_subscription_plans'));
    }

    /**
     * Prüft ob der User auf eine bestimmte Route zugreifen darf
     */
    public function canAccessRoute(string $routeName): bool
    {
        // Erlaubte Routen für deaktivierte Accounts
        $allowedRoutesForDeactivated = [
            'app_profile_index',
            'app_profile_reactivate',
            'app_profile_deactivate',
            'app_profile_change_password',
            'app_profile_security_level',
            'app_profile_hardware_keys',
            'app_logout',
            'app_subscription_plans',
            'app_subscription_invoices',
            'app_subscription_add_payment_method',
            'app_subscription_set_default_payment_method',
            'app_subscription_delete_payment_method',
            'app_subscription_cancel',
            'app_subscription_resume',
        ];

        $user = $this->security->getUser();

        if (!$user instanceof User) {
            return false;
        }

        // Wenn Account deaktiviert ist, nur bestimmte Routen erlauben
        if ($user->isDeactivated()) {
            return in_array($routeName, $allowedRoutesForDeactivated);
        }

        // Wenn Account aktiv ist, alle Routen erlauben
        return true;
    }

    /**
     * Prüft ob der User Tasks erstellen/bearbeiten darf
     */
    public function canManageTasks(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User Orders bearbeiten darf
     */
    public function canManageOrders(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User Laser verwalten darf
     */
    public function canManageLasers(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User Bilder verwalten darf
     */
    public function canManageImages(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User Fonts verwalten darf
     */
    public function canManageFonts(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User Farben verwalten darf
     */
    public function canManageColors(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User Produkte verwalten darf
     */
    public function canManageProducts(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User Grids verwenden darf
     */
    public function canUseGrids(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User den Jig-Generator verwenden darf
     */
    public function canUseJigGenerator(): bool
    {
        return $this->canAccessFeatures();
    }

    /**
     * Prüft ob der User API-Credentials verwalten darf
     */
    public function canManageApiCredentials(): bool
    {
        return $this->isAccountActive();
    }

    /**
     * Prüft ob der User File-Transfer-Credentials verwalten darf
     */
    public function canManageFileTransferCredentials(): bool
    {
        return $this->isAccountActive();
    }
}
