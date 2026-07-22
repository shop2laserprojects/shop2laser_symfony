<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\PasswordValidatorService;
use App\Service\SecurityLevelService;
use App\Service\StripeService;
use App\Service\SubscriptionService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/profile')]
#[IsGranted('ROLE_USER')]
class ProfileController extends AbstractController
{
    public function __construct(
        private StripeService $stripeService,
        private TranslatorInterface $translator,
        private SecurityLevelService $securityLevelService,
        private SubscriptionService $subscriptionService
    ) {
    }


    #[Route('', name: 'app_profile_index')]
    public function index(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            $user->setCompanyName($request->request->get('companyName'));
            $user->setBillingCountry($request->request->get('billingCountry'));

            // Handle data retention settings
            $laserJobRetentionDays = (int)$request->request->get('laserJobRetentionDays');
            $orderRetentionDays = (int)$request->request->get('orderRetentionDays');

            if ($laserJobRetentionDays > 0) {
                $user->setLaserJobRetentionDays($laserJobRetentionDays);
            }

            if ($orderRetentionDays > 0) {
                $user->setOrderRetentionDays($orderRetentionDays);
            }

            $user->setMtime(new DateTime());

            $entityManager->flush();

            // Handle language preference
            $locale = $request->request->get('locale');
            $localeChanged = false;
            if ($locale && in_array($locale, ['en', 'de', 'es'])) {
                // Update the user's locale preference
                $user->setLocale($locale);
                $localeChanged = true;
                $entityManager->flush();
            }

            // Handle unit system preference
            $unitSystem = $request->request->get('unitSystem');
            if ($unitSystem && in_array($unitSystem, ['metric', 'imperial'])) {
                $user->setUnitSystem($unitSystem);
                $entityManager->flush();
            }

            // Handle timezone preference
            $timezone = $request->request->get('timezone');
            if ($timezone) {
                // Validate timezone
                $validTimezones = timezone_identifiers_list();
                if (in_array($timezone, $validTimezones)) {
                    $user->setTimezone($timezone);
                    $entityManager->flush();
                } else {
                    $this->addFlash('danger', $this->translator->trans('profile.timezone_invalid', [], 'profile'));
                }
            }

            // Handle preferred paper settings
            $preferredPaperSize = $request->request->get('preferredPaperSize');
            if ($preferredPaperSize) {
                $validSizes = ['A3', 'A4', 'A5', 'Letter', 'Legal', 'Ledger', 'Tabloid'];
                if (in_array($preferredPaperSize, $validSizes)) {
                    $user->setPreferredPaperSize($preferredPaperSize);
                    $entityManager->flush();
                }
            }

            $preferredPaperOrientation = $request->request->get('preferredPaperOrientation');
            if ($preferredPaperOrientation) {
                if (in_array($preferredPaperOrientation, ['P', 'L'])) {
                    $user->setPreferredPaperOrientation($preferredPaperOrientation);
                    $entityManager->flush();
                }
            }

            if ($localeChanged) {

                // Create a redirect response to go back to the profile page
                $response = $this->redirectToRoute('app_profile_index');

                // Set a cookie with the locale
                $cookie = new Cookie(
                    'locale',      // Cookie name
                    $locale,       // Cookie value
                    time() + 365 * 24 * 60 * 60, // Expires in 1 year
                    '/',           // Path
                    null,          // Domain
                    false,         // Secure
                    false,         // HttpOnly
                    false,         // Raw
                    'lax'          // SameSite
                );
                $response->headers->setCookie($cookie);

                // Also set the locale in the session and request
                if ($request->hasSession()) {
                    $session = $request->getSession();
                    $session->set('_locale', $locale);
                }

                // Set the locale in the request so that translations use the new locale immediately
                $request->setLocale($locale);
                $this->addFlash(
                    'success',
                    $this->translator->trans('profile.update_success', [], 'profile')
                );

                return $response;
            }

            return $this->redirectToRoute('app_profile_index');
        }

        // Load subscription data if user has a subscription
        $subscription = $user->getSubscription();

        // Get available timezones grouped by continent
        $timezones = $this->getGroupedTimezones();

        // Calculate current period usage from UsageEvents
        $currentPeriodUsage = $subscription ? $this->subscriptionService->getCurrentPeriodUsage($user) : 0;

        return $this->render('profile/index.html.twig', [
            'user' => $user,
            'subscription' => $subscription,
            'timezones' => $timezones,
            'currentPeriodUsage' => $currentPeriodUsage,
        ]);
    }

    #[Route('/change-password', name: 'app_profile_change_password')]
    public function changePassword(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        PasswordValidatorService $passwordValidator
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            $currentPassword = $request->request->get('currentPassword');
            $newPassword = $request->request->get('newPassword');
            $confirmPassword = $request->request->get('confirmPassword');

            // Verify current password
            if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
                $this->addFlash('danger',
                    $this->translator->trans('security.password.change.error.current_password_invalid', [],
                        'security'));
                return $this->render('profile/change_password.html.twig', [
                    'error' => true
                ]);
            }

            // Check if new passwords match
            if ($newPassword !== $confirmPassword) {
                $this->addFlash('danger',
                    $this->translator->trans('security.password.change.error.passwords_not_match', [], 'security'));
                return $this->render('profile/change_password.html.twig', [
                    'error' => true
                ]);
            }

            // Validate new password
            $passwordValidation = $passwordValidator->validatePassword($newPassword);
            if (!$passwordValidation['valid']) {
                foreach ($passwordValidation['errors'] as $error) {
                    $this->addFlash('danger', $this->translator->trans($error, [], 'security'));
                }
                return $this->render('profile/change_password.html.twig', [
                    'error' => true
                ]);
            }

            // Update password
            $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
            $user->setPassword($hashedPassword);
            $user->setMtime(new DateTime());

            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('security.password.change.success', [], 'security'));
            return $this->redirectToRoute('app_profile_index');
        }

        return $this->render('profile/change_password.html.twig');
    }

    #[Route('/security/level/{level}', name: 'app_profile_security_level')]
    public function changeSecurityLevel(
        string $level,
        EntityManagerInterface $entityManager
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        $validLevels = ['standard', 'elevated', 'paranoid'];
        if (!in_array($level, $validLevels)) {
            $this->addFlash('danger', $this->translator->trans('security.level.invalid', [], 'security'));
            return $this->redirectToRoute('app_profile_index');
        }

        $user->setSecurityLevel($level);
        $user->setMtime(new DateTime());
        $entityManager->flush();

        $this->addFlash('success',
            $this->translator->trans('security.level.changed', ['%level%' => $level], 'security'));
        return $this->redirectToRoute('app_profile_index');
    }


    #[Route('/security/hardware-keys', name: 'app_profile_hardware_keys')]
    public function hardwareKeys(): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('profile/hardware_keys.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/deactivate', name: 'app_profile_deactivate')]
    public function deactivateAccount(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($request->isMethod('POST')) {
            $confirmation = $request->request->get('confirmation');
            $expectedConfirmation = $this->translator->trans('profile.deactivate_confirmation_keyword', [], 'profile');

            if ($confirmation === $expectedConfirmation) {
                // Deaktiviere den Account
                $user->setIsDeactivated(true);
                $user->setMtime(new DateTime());

                // Entferne API Credentials
                foreach ($user->getApiCredentials() as $credential) {
                    $entityManager->remove($credential);
                }

                // Entferne File Transfer Credentials
                foreach ($user->getFileTransferCredentials() as $credential) {
                    $entityManager->remove($credential);
                }

                // Kündige Stripe-Abonnement falls vorhanden
                $subscription = $user->getSubscription();
                if ($subscription && $subscription->getStripeSubscriptionId() && !$subscription->isTrial()) {
                    try {
                        // Kündige das Abonnement am Periodenende in Stripe
                        $this->stripeService->cancelSubscription($subscription);
                        $this->addFlash('info',
                            $this->translator->trans('profile.subscription_cancelled_with_deactivation', [],
                                'profile'));
                    } catch (Exception $e) {
                        // Log den Fehler, aber blockiere die Deaktivierung nicht
                        error_log('Fehler beim Kündigen des Stripe-Abonnements: ' . $e->getMessage());
                        $this->addFlash('warning', $this->translator->trans('profile.subscription_cancel_error',
                            ['%error%' => $e->getMessage()], 'profile'));
                    }
                }

                $entityManager->flush();

                $this->addFlash('success', $this->translator->trans('profile.account_deactivated', [], 'profile'));

                // Logout nach Deaktivierung - redirect to login page instead
                return $this->redirectToRoute('app_login');
            }

            $this->addFlash(
                'error',
                $this->translator->trans('profile.deactivation_confirmation_invalid', [], 'profile')
            );
        }

        return $this->render('profile/deactivate.html.twig', [
            'user' => $user,
        ]);
    }

    #[Route('/reactivate', name: 'app_profile_reactivate')]
    public function reactivateAccount(EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($user->isDeactivated()) {
            $user->setIsDeactivated(false);
            $user->setMtime(new DateTime());

            // Resume Stripe subscription if it was set to cancel at period end
            $subscription = $user->getSubscription();
            if ($subscription && $subscription->isCancelAtPeriodEnd()) {
                try {
                    $this->stripeService->resumeSubscription($subscription);
                    $this->addFlash(
                        'success',
                        $this->translator->trans('profile.subscription_resumed', [], 'profile')
                    );
                } catch (Exception $e) {
                    // Log error but don't block reactivation
                    error_log('Fehler beim Fortsetzen des Stripe-Abonnements: ' . $e->getMessage());
                    $this->addFlash(
                        'warning',
                        $this->translator->trans(
                            'profile.subscription_resume_error',
                            ['%error%' => $e->getMessage()],
                            'profile'
                        )
                    );
                }
            }
            
            $entityManager->flush();

            $this->addFlash('success', $this->translator->trans('profile.account_reactivated', [], 'profile'));
        }

        return $this->redirectToRoute('app_profile_index');
    }

    /**
     * Get timezones grouped by continent for better UX
     */
    private function getGroupedTimezones(): array
    {
        $timezones = timezone_identifiers_list();
        $grouped = [];

        foreach ($timezones as $timezone) {
            // Skip deprecated timezones
            if (strpos($timezone, '/') === false) {
                continue;
            }

            $parts = explode('/', $timezone, 2);
            $continent = $parts[0];
            
            // Skip some less common timezone groups
            if (in_array($continent, ['Antarctica', 'Arctic', 'Indian', 'Pacific']) && 
                !in_array($timezone, ['Pacific/Auckland', 'Pacific/Fiji', 'Pacific/Honolulu', 'Pacific/Tahiti'])) {
                continue;
            }

            // Create human-readable labels
            $label = str_replace('_', ' ', $parts[1]);
            
            $grouped[$continent][$timezone] = $label;
        }

        // Sort continents and cities
        ksort($grouped);
        foreach ($grouped as &$cities) {
            asort($cities);
        }

        return $grouped;
    }

}
