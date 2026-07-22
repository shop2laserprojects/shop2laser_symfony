<?php

namespace App\Controller;

use App\Config\SubscriptionPlans;
use App\Config\SubscriptionStatuses;
use App\Service\StripeService;
use App\Service\SubscriptionService;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use ValueError;

#[Route('/subscription')]
#[IsGranted('ROLE_USER')]
class SubscriptionController extends AbstractController
{
    public function __construct(
        private SubscriptionService $subscriptionService,
        private StripeService $stripeService,
        private TranslatorInterface $translator
    ) {
    }


    #[Route('/select-plan/{plan}', name: 'app_subscription_select_plan')]
    public function selectPlan(string $plan, Request $request): Response
    {
        $user = $this->getUser();
        $subscription = $user->getSubscription();

        // Validate the plan
        try {
            $selectedPlan = SubscriptionPlans::from($plan);
        } catch (ValueError $e) {
            $this->addFlash('danger', 'Invalid subscription plan');
            return $this->redirectToRoute('app_profile_index');
        }

        // If the user already has an active subscription, redirect to customer portal
        // BUT: allow new plan selection if subscription is canceled or marked for cancellation
        if ($subscription
            && !$subscription->isTrial()
            && $subscription->getStripeSubscriptionId()
            && !$subscription->isCancelAtPeriodEnd()
            && $subscription->getStatus() !== SubscriptionStatuses::Canceled
        ) {
            try {
                $portalUrl = $this->stripeService->createCustomerPortalSession(
                    $subscription->getStripeCustomerId(),
                    $this->generateUrl('app_profile_index', [], UrlGeneratorInterface::ABSOLUTE_URL)
                );
                return $this->redirect($portalUrl);
            } catch (Exception $e) {
                $this->addFlash('danger', 'Failed to create portal session: ' . $e->getMessage());
                return $this->redirectToRoute('app_profile_index');
            }
        }

        // If the user is selecting a trial plan, create a trial subscription
        if ($selectedPlan === SubscriptionPlans::Trial) {
            try {
                // Create a Stripe customer if needed
                if (!$subscription || !$subscription->getStripeCustomerId()) {
                    $customer = $this->stripeService->createCustomer($user);
                    if (!$subscription) {
                        $subscription = $this->subscriptionService->createSubscription(
                            $user,
                            $selectedPlan,
                            $customer->id
                        );
                    } else {
                        $subscription->setStripeCustomerId($customer->id);
                    }
                }

                $this->addFlash('success',
                    $this->translator->trans('subscription.flash.trial_created', [], 'subscription'));
                return $this->redirectToRoute('app_profile_index');
            } catch (Exception $e) {
                $this->addFlash('danger', 'Failed to create trial subscription: ' . $e->getMessage());
                return $this->redirectToRoute('app_profile_index');
            }
        }

        // For paid plans, create a Stripe Checkout session
        try {
            $successUrl = $this->generateUrl(
                'app_subscription_checkout_success',
                [],
                UrlGeneratorInterface::ABSOLUTE_URL
            );
            $cancelUrl = $this->generateUrl('app_profile_index', [], UrlGeneratorInterface::ABSOLUTE_URL);

            $checkoutUrl = $this->stripeService->createCheckoutSession(
                $user,
                $selectedPlan,
                $successUrl,
                $cancelUrl
            );

            return $this->redirect($checkoutUrl);
        } catch (Exception $e) {
            $this->addFlash('danger', 'Failed to create checkout session: ' . $e->getMessage());
            return $this->redirectToRoute('app_profile_index');
        }
    }

    #[Route('/checkout-success', name: 'app_subscription_checkout_success')]
    public function checkoutSuccess(): Response
    {
        $this->addFlash(
            'success',
            $this->translator->trans('subscription.flash.subscription_created', [], 'subscription')
        );
        return $this->redirectToRoute('app_profile_index');
    }

    #[Route('/manage', name: 'app_subscription_manage')]
    public function manage(): Response
    {
        $user = $this->getUser();
        $subscription = $user->getSubscription();

        // If the user doesn't have a subscription, redirect to the profile page
        if (!$subscription || !$subscription->getStripeCustomerId()) {
            $this->addFlash('danger', 'No subscription found');
            return $this->redirectToRoute('app_profile_index');
        }

        // Redirect to Stripe Customer Portal
        try {
            $portalUrl = $this->stripeService->createCustomerPortalSession(
                $subscription->getStripeCustomerId(),
                $this->generateUrl('app_profile_index', [], UrlGeneratorInterface::ABSOLUTE_URL)
            );
            return $this->redirect($portalUrl);
        } catch (Exception $e) {
            $this->addFlash('danger', 'Failed to create portal session: ' . $e->getMessage());
            return $this->redirectToRoute('app_profile_index');
        }
    }
}
