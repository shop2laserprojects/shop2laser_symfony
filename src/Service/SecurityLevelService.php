<?php

namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

class SecurityLevelService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GeoLocationService $geoLocationService
    ) {
    }

    /**
     * Get session timeout in seconds based on security level
     */
    public function getSessionTimeout(User $user): int
    {
        $level = $user->getSecurityLevel() ?? 'standard';

        return match ($level) {
            'standard' => 24 * 60 * 60,  // 24 hours
            'elevated' => 8 * 60 * 60,   // 8 hours
            'paranoid' => 2 * 60 * 60,   // 2 hours
            default => 24 * 60 * 60,     // Default to 24 hours
        };
    }

    /**
     * Check if 2FA should be enforced based on security level
     */
    public function shouldEnforce2FA(User $user): bool
    {
        $level = $user->getSecurityLevel() ?? 'standard';

        return match ($level) {
            'standard' => false,         // 2FA optional
            'elevated' => false,         // 2FA recommended but not enforced
            'paranoid' => true,          // 2FA required for every login
            default => false,
        };
    }

    /**
     * Check if device should be trusted based on security level
     * Note: This is now handled by the scheb/2fa-trusted-device package
     */
    public function shouldTrustDevice(User $user): bool
    {
        $level = $user->getSecurityLevel() ?? 'standard';

        return match ($level) {
            'standard' => true,          // Allow trusted devices for 30 days
            'elevated' => true,          // Allow trusted devices for 7 days
            'paranoid' => false,         // Never trust devices
            default => true,
        };
    }

    /**
     * Get trusted device duration in seconds
     * Note: This is now handled by the scheb/2fa-trusted-device package configuration
     */
    public function getTrustedDeviceDuration(User $user): int
    {
        $level = $user->getSecurityLevel() ?? 'standard';

        return match ($level) {
            'standard' => 30 * 24 * 60 * 60,  // 30 days
            'elevated' => 7 * 24 * 60 * 60,   // 7 days
            'paranoid' => 0,                  // Never trust
            default => 30 * 24 * 60 * 60,    // Default to 30 days
        };
    }

    /**
     * Check if 2FA is required for this login attempt
     * Note: Trusted device checking is now handled by scheb/2fa-trusted-device package
     */
    public function requires2FA(User $user, Request $request): bool
    {
        // If user doesn't have 2FA enabled, it's not required
        if (!$user->isTwoFactorEnabled()) {
            return false;
        }

        // If security level enforces 2FA, it's always required
        if ($this->shouldEnforce2FA($user)) {
            return true;
        }

        // For paranoid level, always require 2FA regardless of trusted devices
        if ($user->getSecurityLevel() === 'paranoid') {
            return true;
        }

        // Otherwise, let the scheb/2fa-trusted-device package handle trusted device logic
        return true;
    }

    /**
     * Get security level description
     */
    public function getSecurityLevelDescription(string $level): array
    {
        return match ($level) {
            'standard' => [
                'session_timeout' => '24 hours',
                'trusted_devices' => '30 days',
                '2fa_enforcement' => 'Optional',
                'description' => 'Balanced security with user-friendly settings'
            ],
            'elevated' => [
                'session_timeout' => '8 hours',
                'trusted_devices' => '7 days',
                '2fa_enforcement' => 'Recommended',
                'description' => 'Enhanced security with shorter timeouts'
            ],
            'paranoid' => [
                'session_timeout' => '2 hours',
                'trusted_devices' => 'Never',
                '2fa_enforcement' => 'Always required',
                'description' => 'Maximum security, 2FA required for every login'
            ],
            default => [
                'session_timeout' => '24 hours',
                'trusted_devices' => '30 days',
                '2fa_enforcement' => 'Optional',
                'description' => 'Default security settings'
            ]
        };
    }
}
