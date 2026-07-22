<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "OrderImportRequest",
    description: "Hauptschema für den Order Import",
    type: "object",
    example: [
        "orders" => [
            [
                "order_number" => "ORD-2025-001",
                "channel" => "shopify",
                "customer" => [
                    "firstname" => "Max",
                    "lastname" => "Mustermann"
                ],
                "positions" => [
                    [
                        "sku" => "kugelschreiber-123",
                        "elements" => [
                            [
                                "type" => "text",
                                "text" => "Max Mustermann"
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ]
)]
class OrderImportRequestDto
{
    #[OA\Property(
        description: "Array von zu importierenden Bestellungen",
        type: "array",
        minItems: 1,
        maxItems: 1000,
        items: new OA\Items(ref: "#/components/schemas/Order")
    )]
    #[Assert\NotNull(message: "orders ist ein Pflichtfeld")]
    #[Assert\Valid]
    #[Assert\Count(
        min: 1,
        max: 1000,
        minMessage: "Mindestens eine Bestellung erforderlich",
        maxMessage: "Maximal 1000 Bestellungen pro Import"
    )]
    public array $orders = [];

    public function __construct(array $orders = [])
    {
        $this->orders = $orders;
    }
}
