<?php

namespace App\Service;

use App\Config\ApiServices;
use App\Entity\User;
use App\Repository\ApiServiceAccessRepository;
use App\Repository\SubscriptionRepository;

class ApiAccessService
{
    public function __construct(
        private ApiServiceAccessRepository $apiServiceAccessRepository,
        private SubscriptionRepository $subscriptionRepository,
        private SubscriptionService $subscriptionService
    ) {
    }

    /**
     * Check if a user has access to a specific API service
     */
    public function hasAccess(User $user, string $service): bool
    {
        // 1. Check if the user has a manual access grant
        if ($this->apiServiceAccessRepository->hasManualAccess($user, $service)) {
            return true;
        }

        // 2. Check if the service is available in the user's subscription plan
        $subscription = $this->subscriptionRepository->findOneBy(['user' => $user]);

        if ($subscription && $subscription->isActive()) {
            // 3. For trial subscriptions, check if the user has reached their engravings limit
            if ($subscription->isTrial() && $this->subscriptionService->hasReachedEngravingsLimit($user)) {
                return false;
            }

            $availableServices = $subscription->getPlan()->getAvailableApiServices();
            return in_array($service, $availableServices);
        }

        return false;
    }

    /**
     * Get the reason why a user doesn't have access to a service
     */
    public function getAccessDeniedReason(User $user, string $service): ?string
    {
        $subscription = $this->subscriptionRepository->findOneBy(['user' => $user]);

        if (!$subscription) {
            return 'no_subscription';
        }

        if (!$subscription->isActive()) {
            return 'subscription_inactive';
        }

        // Check if trial user has reached engravings limit
        if ($subscription->isTrial() && $this->subscriptionService->hasReachedEngravingsLimit($user)) {
            return 'trial_limit_reached';
        }

        $availableServices = $subscription->getPlan()->getAvailableApiServices();
        if (!in_array($service, $availableServices)) {
            return 'not_in_plan';
        }

        return null; // No reason for denial found
    }

    /**
     * Get all available API services for a user
     */
    public function getAvailableServicesForUser(User $user): array
    {
        $allServices = ApiServices::getAll();
        $availableServices = [];

        foreach ($allServices as $serviceId => $serviceConfig) {
            if ($this->hasAccess($user, $serviceId)) {
                $availableServices[$serviceId] = $serviceConfig;
            }
        }

        return $availableServices;
    }

    /**
     * Check if a user has manual access to a service
     */
    public function hasManualAccess(User $user, string $service): bool
    {
        return $this->apiServiceAccessRepository->hasManualAccess($user, $service);
    }
}
