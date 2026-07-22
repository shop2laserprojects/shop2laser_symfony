<?php

namespace App\Service;

class PasswordValidatorService
{
    public const MIN_LENGTH = 8;

    /**
     * Validates a password against all requirements
     *
     * @param string $password
     * @return array Array of validation results with keys: valid, errors, requirements
     */
    public function validatePassword(string $password): array
    {
        $requirements = $this->getPasswordRequirements();
        $errors = [];

        // Check minimum length
        if (strlen($password) < self::MIN_LENGTH) {
            $errors[] = 'security.password.validation.min_length';
        }

        // Check for uppercase letter
        if (!preg_match('/[A-Z]/', $password)) {
            $errors[] = 'security.password.validation.uppercase';
        }

        // Check for lowercase letter
        if (!preg_match('/[a-z]/', $password)) {
            $errors[] = 'security.password.validation.lowercase';
        }

        // Check for number
        if (!preg_match('/[0-9]/', $password)) {
            $errors[] = 'security.password.validation.number';
        }

        // Check for special character
        if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
            $errors[] = 'security.password.validation.special_char';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'requirements' => $requirements
        ];
    }

    /**
     * Get individual requirement validation status
     *
     * @param string $password
     * @return array
     */
    public function getRequirementStatus(string $password): array
    {
        return [
            'min_length' => strlen($password) >= self::MIN_LENGTH,
            'uppercase' => preg_match('/[A-Z]/', $password) === 1,
            'lowercase' => preg_match('/[a-z]/', $password) === 1,
            'number' => preg_match('/[0-9]/', $password) === 1,
            'special_char' => preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password) === 1,
        ];
    }

    /**
     * Get password requirements for display
     *
     * @return array
     */
    public function getPasswordRequirements(): array
    {
        return [
            'min_length' => 'password.requirements.min_length',
            'uppercase' => 'password.requirements.uppercase',
            'lowercase' => 'password.requirements.lowercase',
            'number' => 'password.requirements.number',
            'special_char' => 'password.requirements.special_char',
        ];
    }
}
