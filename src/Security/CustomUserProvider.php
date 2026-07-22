<?php

namespace App\Security;

use App\Entity\User;
use App\Service\CustomerNumberService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

class CustomUserProvider implements UserProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomerNumberService $customerNumberService
    ) {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $user = null;

        // First try to find by email address
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $user = $this->entityManager->getRepository(User::class)
                ->findOneBy(['emailAddress' => $identifier]);
        }

        // If not found and identifier looks like a customer number, try that
        if (!$user && $this->customerNumberService->validateCustomerNumberFormat($identifier)) {
            $user = $this->entityManager->getRepository(User::class)
                ->findOneBy(['customerNumber' => $identifier]);
        }

        // If still not found, try customer number without format validation (for backwards compatibility)
        if (!$user) {
            $user = $this->entityManager->getRepository(User::class)
                ->findOneBy(['customerNumber' => $identifier]);
        }

        if (!$user) {
            throw new UserNotFoundException(sprintf('User "%s" not found.', $identifier));
        }

        return $user;
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Invalid user class "%s".', get_class($user)));
        }

        $reloadedUser = $this->entityManager->getRepository(User::class)
            ->find($user->getUuid());

        if (!$reloadedUser) {
            throw new UserNotFoundException(sprintf('User with UUID "%s" not found.', $user->getUuid()));
        }

        return $reloadedUser;
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class || is_subclass_of($class, User::class);
    }
}
