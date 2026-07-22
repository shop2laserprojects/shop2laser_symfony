<?php

namespace App\Validator\Constraints;

use Symfony\Component\Validator\Constraint;

#[\Attribute]
class UniqueImageName extends Constraint
{
    public string $message = 'image.validation.name_already_exists';
    public bool $autoGenerate = false;

    public function __construct(
        ?array $options = null,
        ?string $message = null,
        ?bool $autoGenerate = null,
        ?array $groups = null,
        mixed $payload = null
    ) {
        parent::__construct($options, $groups, $payload);

        $this->message = $message ?? $this->message;
        $this->autoGenerate = $autoGenerate ?? $this->autoGenerate;
    }

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
