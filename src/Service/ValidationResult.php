<?php

namespace App\Service;

class ValidationResult
{
    private bool $valid;
    private array $errors;

    public function __construct(bool $valid = true, array $errors = [])
    {
        $this->valid = $valid;
        $this->errors = $errors;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function addError(string $error): void
    {
        $this->errors[] = $error;
        $this->valid = false;
    }

    public function hasErrors(): bool
    {
        return !empty($this->errors);
    }
}
