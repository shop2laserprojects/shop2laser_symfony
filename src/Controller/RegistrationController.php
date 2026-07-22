<?php

namespace App\Controller;

use App\Config\SubscriptionPlans;
use App\Entity\EmailVerificationToken;
use App\Entity\User;
use App\Event\UserRegisteredEvent;
use App\Repository\CouponRepository;
use App\Service\CountryService;
use App\Service\CustomerNumberService;
use App\Service\PasswordValidatorService;
use App\Service\StripeService;
use App\Service\SubscriptionService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        MailerInterface $mailer,
        StripeService $stripeService,
        SubscriptionService $subscriptionService,
        TranslatorInterface $translator,
        CouponRepository $couponRepository,
        PasswordValidatorService $passwordValidator,
        EventDispatcherInterface $eventDispatcher,
        CountryService $countryService,
        CustomerNumberService $customerNumberService
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        if ($request->isMethod('POST')) {
            $email = $request->request->get('emailAddress');
            $companyName = $request->request->get('companyName');
            $billingCountry = $request->request->get('billingCountry');
            $plainPassword = $request->request->get('password');
            $couponCode = $request->request->get('couponCode');
            $agbAccepted = $request->request->get('agbAccepted');

            // Check if Terms and Conditions and Privacy Policy were accepted
            if (!$agbAccepted) {
                $this->addFlash('danger',
                    $translator->trans('security.register.error.terms_not_accepted', [], 'security'));
                return $this->redirectToRoute('app_register');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addFlash('danger', $translator->trans('security.register.error.invalid_email', [], 'security'));
                return $this->redirectToRoute('app_register');
            }

            $existingUser = $entityManager->getRepository(User::class)
                ->findOneBy(['emailAddress' => $email]);
            if ($existingUser) {
                $this->addFlash('danger', $translator->trans('security.register.error.email_exists', [], 'security'));
                return $this->redirectToRoute('app_register');
            }

            // Validate password
            $passwordValidation = $passwordValidator->validatePassword($plainPassword);
            if (!$passwordValidation['valid']) {
                foreach ($passwordValidation['errors'] as $error) {
                    $this->addFlash('danger', $translator->trans($error, [], 'security'));
                }

                // Return to the form with the submitted data
                return $this->render('security/register.html.twig', [
                    'last_email' => $email,
                    'last_company_name' => $companyName,
                    'last_billing_country' => $billingCountry,
                    'last_coupon_code' => $couponCode,
                    'grouped_countries' => $countryService->getGroupedCountries($request->getLocale()),
                    'group_translations' => $countryService->getGroupTranslations($request->getLocale()),
                    'default_country' => $countryService->getDefaultCountry($request->getLocale())
                ]);
            }

            $user = new User();
            $user->setEmailAddress($email);
            $user->setCompanyName($companyName);
            $user->setBillingCountry($billingCountry);
            $user->setFailedLoginAttempts(0);

            // Store the current locale with the user
            $user->setLocale($request->getLocale());

            // Set unit system based on locale
            // English -> Imperial, German -> Metric
            $unitSystem = $request->getLocale() === 'en' ? 'imperial' : 'metric';
            $user->setUnitSystem($unitSystem);

            $now = new DateTime();
            $user->setMtime($now);
            $user->setCtime($now);

            $user->setRoles(['ROLE_USER']);
            $user->setIsVerified(false);

            // Set new registrations as demo accounts
            $user->setIsDemoAccount(true);

            $hashedPassword = $passwordHasher->hashPassword($user, $plainPassword);
            $user->setPassword($hashedPassword);

            // Generate customer number
            try {
                $customerNumber = $customerNumberService->generateCustomerNumber();
                $user->setCustomerNumber($customerNumber);
            } catch (\RuntimeException $e) {
                // Log error but continue registration without customer number
                // Customer number can be generated later if needed
            }

            $entityManager->persist($user);
            $entityManager->flush();

            // Create verification token
            $verificationToken = new EmailVerificationToken();
            $verificationToken->setUser($user);
            $verificationToken->setToken(bin2hex(random_bytes(32)));
            $verificationToken->setExpiresAt(new DateTime('+24 hours'));

            $entityManager->persist($verificationToken);
            $entityManager->flush();

            // Check for coupon code from form or session
            $subscriptionPlan = SubscriptionPlans::Trial;
            $coupon = null;

            // Check if there's a coupon code in the session
            $sessionCouponCode = $request->getSession()->get('registration_coupon_code');
            if (!$couponCode && $sessionCouponCode) {
                $couponCode = $sessionCouponCode;
            }

            if ($couponCode) {
                $coupon = $couponRepository->findValidCouponByCode($couponCode);

                if ($coupon) {
                    // Store the coupon code in the user entity
                    $user->setRegistrationCouponCode($couponCode);

                    // Increment usage count
                    $coupon->incrementUsageCount();
                    $entityManager->persist($coupon);
                    $entityManager->flush();

                    $this->addFlash('success',
                        $translator->trans('security.register.error.coupon_applied', [], 'security'));
                } else {
                    $this->addFlash('danger',
                        $translator->trans('security.register.error.invalid_coupon', [], 'security'));
                }
            }

            // Clear the session coupon code
            $request->getSession()->remove('registration_coupon_code');

            // ALWAYS create a Trial subscription first (works without Stripe)
            $subscription = $subscriptionService->createSubscription(
                $user,
                $subscriptionPlan,
                null // No Stripe customer ID yet
            );

            // Then try to create Stripe customer and link it (optional)
            try {
                $customer = $stripeService->createCustomer($user);

                // Link the existing subscription with Stripe customer
                $subscription->setStripeCustomerId($customer->id);
                $entityManager->flush();
            } catch (Exception $e) {
                // Stripe failed, but subscription already exists locally
                // Log the error for admin notification but continue with registration
                // $logger->error('Failed to create Stripe customer: ' . $e->getMessage());
            }

            // Generate verification URL
            $verificationUrl = $this->generateUrl(
                'app_verify_email',
                ['token' => $verificationToken->getToken()],
                UrlGeneratorInterface::ABSOLUTE_URL
            );

            // Get the current locale
            $locale = $request->getLocale();

            $emailMessage = (new TemplatedEmail())
                ->from(new Address('info@example.com',
                    $translator->trans('security.register.email.sender_name', [], 'security', $locale)))
                ->to(new Address($email))
                ->subject($translator->trans('security.register.email.subject', [], 'security', $locale))
                ->htmlTemplate('email/register_email.' . $locale . '.html.twig')
                ->textTemplate('email/register_email.' . $locale . '.txt.twig')
                ->context([
                    'user' => $user,
                    'registrationDate' => $now,
                    'verificationUrl' => $verificationUrl,
                ]);

            $mailer->send($emailMessage);

            // Store the user ID in the session for admin notification
            $request->getSession()->set('new_user_registered', $user->getUuid());

            // Dispatch user registered event
            $event = new UserRegisteredEvent($user);
            $eventDispatcher->dispatch($event, UserRegisteredEvent::NAME);

            // Store registration info in session for login page
            $request->getSession()->set('just_registered', true);
            $request->getSession()->set('registration_email', $email);

            // No flash message needed - the blue section on login page will handle this
            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/register.html.twig', [
            'grouped_countries' => $countryService->getGroupedCountries($request->getLocale()),
            'group_translations' => $countryService->getGroupTranslations($request->getLocale()),
            'default_country' => $countryService->getDefaultCountry($request->getLocale())
        ]);
    }
}
