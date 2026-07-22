<?php

namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class BackupCodeService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public function validateBackupCode(User $user, string $code): bool
    {
        $backupCodes = $user->getBackupCodes();
        if (!$backupCodes) {
            return false;
        }

        // Check if any of the backup codes match (support both hashed and plain text for migration)
        foreach ($backupCodes as $index => $storedCode) {
            $codeToCheck = strtoupper(trim($code));

            // Check if it's a hashed code
            if (str_starts_with($storedCode, '$')) {
                // It's hashed, verify it
                if (password_verify($codeToCheck, $storedCode)) {
                    $this->removeUsedBackupCode($user, $index);
                    return true;
                }
            } else {
                // It's plain text (legacy), compare directly
                if ($storedCode === $codeToCheck) {
                    $this->removeUsedBackupCode($user, $index);
                    return true;
                }
            }
        }

        return false;
    }

    private function removeUsedBackupCode(User $user, int $index): void
    {
        $backupCodes = $user->getBackupCodes();
        unset($backupCodes[$index]);
        $user->setBackupCodes(array_values($backupCodes));
        $this->entityManager->flush();
    }

    public function generateBackupCodes(User $user, int $count = 10): array
    {
        $codes = [];
        $hashedCodes = [];

        for ($i = 0; $i < $count; $i++) {
            $code = strtoupper(substr(str_replace(['/', '+', '='], '', base64_encode(random_bytes(6))), 0, 8));
            $codes[] = $code;
            $hashedCodes[] = password_hash($code, PASSWORD_DEFAULT);
        }

        $user->setBackupCodes($hashedCodes);
        $this->entityManager->flush();

        return $codes; // Return plain codes for display to user
    }

    public function hashExistingBackupCodes(User $user): void
    {
        $backupCodes = $user->getBackupCodes();
        if (!$backupCodes) {
            return;
        }

        $hashedCodes = [];
        foreach ($backupCodes as $code) {
            // Only hash if not already hashed
            if (!str_starts_with($code, '$')) {
                $hashedCodes[] = password_hash($code, PASSWORD_DEFAULT);
            } else {
                $hashedCodes[] = $code;
            }
        }

        $user->setBackupCodes($hashedCodes);
        $this->entityManager->flush();
    }
}
