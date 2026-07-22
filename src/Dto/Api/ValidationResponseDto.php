<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "ValidationResponse",
    description: "Validation-Response für JSON-Strukturprüfung",
    type: "object",
    example: [
        "valid" => true,
        "errors" => []
    ]
)]
class ValidationResponseDto
{
    #[OA\Property(
        description: "Ist die JSON-Struktur valide",
        type: "boolean",
        example: true
    )]
    #[Assert\Type(type: "boolean")]
    public bool $valid;

    #[OA\Property(
        description: "Liste von Validierungsfehlern",
        type: "array",
        items: new OA\Items(type: "string")
    )]
    public array $errors = [];

    public function __construct(bool $valid, array $errors = [])
    {
        $this->valid = $valid;
        $this->errors = $errors;
    }
}
