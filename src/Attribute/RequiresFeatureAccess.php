<?php

namespace App\Attribute;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
class RequiresFeatureAccess
{
    public function __construct(
        public readonly string $feature
    ) {
    }
}
