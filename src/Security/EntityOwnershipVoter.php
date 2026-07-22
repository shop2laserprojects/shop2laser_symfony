<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * A voter to check if a user is the owner of an entity.
 * This voter works with any entity that has a getUserId() or getUser() method.
 */
class EntityOwnershipVoter extends Voter
{
    public const VIEW = 'view';
    public const EDIT = 'edit';
    public const DELETE = 'delete';

    private Security $security;

    public function __construct(Security $security)
    {
        $this->security = $security;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        // If the attribute isn't one we support, return false
        if (!in_array($attribute, [self::VIEW, self::EDIT, self::DELETE])) {
            return false;
        }

        // Only vote on objects that have a getUserId() or getUser() method
        if (!is_object($subject)) {
            return false;
        }

        $methods = get_class_methods($subject);
        if (!in_array('getUserId', $methods) && !in_array('getUser', $methods)) {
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

        // ROLE_ADMIN can do anything
        if ($this->security->isGranted('ROLE_ADMIN')) {
            return true;
        }

        // Get the entity owner
        $entityUser = null;
        if (method_exists($subject, 'getUserId')) {
            $entityUser = $subject->getUserId();
        } elseif (method_exists($subject, 'getUser')) {
            $entityUser = $subject->getUser();
        }

        // If we can't determine the owner, deny access
        if (!$entityUser instanceof User) {
            return false;
        }

        // Check if the user is the owner of the entity
        return $user->getUuid() === $entityUser->getUuid();
    }
}
