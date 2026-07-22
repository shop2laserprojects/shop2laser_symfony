<?php

namespace App\Security;

use App\Entity\Task;
use App\Entity\User;
use App\Service\SubscriptionService;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class SubscriptionVoter extends Voter
{
    public const CREATE_TASK = 'create_task';
    public const PROCESS_TASK = 'process_task';

    public function __construct(
        private SubscriptionService $subscriptionService
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        // If the attribute isn't one we support, return false
        if (!in_array($attribute, [self::CREATE_TASK, self::PROCESS_TASK])) {
            return false;
        }

        // Only vote on Task objects or null (for CREATE_TASK)
        if ($attribute === self::PROCESS_TASK && !$subject instanceof Task) {
            return false;
        }

        return true;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            // The user must be logged in; if not, deny access
            return false;
        }

        // Check if the user has an active subscription
        if (!$user->hasActiveSubscription()) {
            return false;
        }

        // Check if the user has reached their engravings limit
        if ($this->subscriptionService->hasReachedEngravingsLimit($user)) {
            return false;
        }

        return true;
    }
}
