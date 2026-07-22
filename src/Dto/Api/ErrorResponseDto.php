<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;
use App\Dto\Api\ErrorDetailDto;

#[OA\Schema(
    schema: "ErrorResponse",
    description: "Fehler-Response für API-Aufrufe",
    type: "object",
    example: [
        "error" => "validation_error",
        "message" => "Invalid JSON structure",
        "details" => [
            [
                "row" => 12,
                "message" => "Product not found - SKU: 'invalid-sku'",
                "order_number" => "ORD-123",
                "sku" => "invalid-sku"
            ]
        ]
    ]
)]
class ErrorResponseDto
{
    #[OA\Property(
        description: "Fehlertyp",
        type: "string",
        example: "validation_error"
    )]
    public string $error;

    #[OA\Property(
        description: "Fehlerbeschreibung",
        type: "string",
        example: "Invalid JSON structure"
    )]
    public string $message;

    #[OA\Property(
        description: "Detaillierte Fehlerinformationen",
        type: "array",
        items: new OA\Items(
            type: "object",
            properties: [
                "row" => new OA\Property(property: "row", type: "integer", example: 12),
                "message" => new OA\Property(property: "message", type: "string", example: "Product not found"),
                "order_number" => new OA\Property(property: "order_number", type: "string", example: "ORD-123"),
                "sku" => new OA\Property(property: "sku", type: "string", example: "invalid-sku")
            ]
        )
    )]
    #[Assert\Valid]
    public array $details = [];

    public function __construct(
        string $error,
        string $message,
        array $details = []
    ) {
        $this->error = $error;
        $this->message = $message;
        $this->details = $details;
    }
}
