<?php

namespace App\Twig;

use App\Entity\User;
use App\Service\SubscriptionService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class SubscriptionExtension extends AbstractExtension
{
    public function __construct(
        private SubscriptionService $subscriptionService
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('get_current_period_usage', [$this, 'getCurrentPeriodUsage']),
        ];
    }

    /**
     * Get current period usage for a user
     *
     * @throws \InvalidArgumentException if user is null
     */
    public function getCurrentPeriodUsage(User $user): int
    {
        return $this->subscriptionService->getCurrentPeriodUsage($user);
    }
}
