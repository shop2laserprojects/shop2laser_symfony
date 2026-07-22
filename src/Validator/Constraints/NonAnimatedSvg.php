<?php

namespace App\Validator\Constraints;

use Attribute;
use Symfony\Component\Validator\Constraint;

#[Attribute]
class NonAnimatedSvg extends Constraint
{
    public string $message = 'image.validation.no_animations';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
