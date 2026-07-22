<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "ErrorDetail",
    description: "Detaillierte Fehlerinformation",
    type: "object",
    example: [
        "row" => 12,
        "message" => "Product not found - SKU: 'invalid-sku'",
        "order_number" => "ORD-123",
        "sku" => "invalid-sku"
    ]
)]
class ErrorDetailDto
{
    #[OA\Property(
        description: "Zeilennummer mit Fehler",
        type: "integer",
        minimum: 0,
        example: 12
    )]
    #[Assert\PositiveOrZero]
    public ?int $row = null;

    #[OA\Property(
        description: "Fehlerbeschreibung",
        type: "string",
        example: "Product not found - SKU: 'invalid-sku'"
    )]
    public string $message;

    #[OA\Property(
        description: "Betroffene Bestellnummer",
        type: "string",
        example: "ORD-123"
    )]
    public ?string $order_number = null;

    #[OA\Property(
        description: "Betroffene SKU",
        type: "string",
        example: "invalid-sku"
    )]
    public ?string $sku = null;

    public function __construct(
        string $message,
        ?int $row = null,
        ?string $order_number = null,
        ?string $sku = null
    ) {
        $this->message = $message;
        $this->row = $row;
        $this->order_number = $order_number;
        $this->sku = $sku;
    }
}
