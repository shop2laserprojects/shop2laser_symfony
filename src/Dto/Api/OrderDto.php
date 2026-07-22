<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "Order",
    description: "Schema für eine einzelne Bestellung",
    type: "object",
    example: [
        "order_number" => "ORD-2025-001",
        "external_id" => "230",
        "channel" => "shopify",
        "channel_name" => "Mein Shopify Store",
        "customer" => [
            "firstname" => "Max",
            "lastname" => "Mustermann"
        ],
        "positions" => [
            [
                "sku" => "kugelschreiber-123",
                "title" => "Premium Kugelschreiber",
                "price" => 19.99,
                "external_reference" => "line_item_230_1",
                "sides" => 1,
                "elements" => [
                    [
                        "type" => "text",
                        "text" => "Max Mustermann",
                        "font" => "Go Noto Kurrent-Regular",
                        "alignment" => "center"
                    ],
                    [
                        "type" => "image",
                        "icon" => "user-icon",
                        "width" => 20.0,
                        "height" => 20.0
                    ]
                ]
            ]
        ]
    ]
)]
class OrderDto
{
    #[OA\Property(
        description: "Eindeutige Bestellnummer (Pflichtfeld)",
        type: "string",
        maxLength: 255,
        minLength: 1,
        example: "ORD-2025-001"
    )]
    #[Assert\NotBlank(message: "order_number ist ein Pflichtfeld")]
    #[Assert\Length(
        min: 1,
        max: 255,
        minMessage: "order_number muss mindestens 1 Zeichen lang sein",
        maxMessage: "order_number darf maximal 255 Zeichen lang sein"
    )]
    public ?string $order_number = null;

    #[OA\Property(
        description: "Externe Referenz-ID",
        type: "string",
        maxLength: 255,
        example: "230"
    )]
    #[Assert\Length(max: 255, maxMessage: "external_id darf maximal 255 Zeichen lang sein")]
    public ?string $external_id = null;

    #[OA\Property(
        description: "Vertriebskanal der Bestellung",
        type: "string",
        enum: ["json_import", "shopify", "etsy", "amazon", "ebay", "jtl", "sap", "billbee", "shopware", "woocommerce"],
        default: "json_import",
        example: "shopify"
    )]
    #[Assert\Choice(
        choices: [
            "json_import",
            "shopify",
            "etsy",
            "amazon",
            "ebay",
            "jtl",
            "sap",
            "billbee",
            "shopware",
            "woocommerce"
        ],
        message: "Ungültiger Channel. Erlaubt sind: {{ choices }}"
    )]
    public string $channel = "json_import";

    #[OA\Property(
        description: "Anzeigename des Vertriebskanals",
        type: "string",
        maxLength: 255,
        example: "Mein Shopify Store"
    )]
    #[Assert\Length(max: 255, maxMessage: "channel_name darf maximal 255 Zeichen lang sein")]
    public ?string $channel_name = null;

    #[OA\Property(
        description: "Status der Bestellung im Verarbeitungsprozess",
        type: "string",
        enum: ["toProcess", "partiallyProcessed", "processed", "skipped"],
        example: "toProcess"
    )]
    #[Assert\Choice(
        choices: ["toProcess", "partiallyProcessed", "processed", "skipped"],
        message: "Ungültiger Status. Erlaubt sind: {{ choices }}"
    )]
    public ?string $status = null;

    #[OA\Property(
        description: "Kundendaten",
        type: "object",
        properties: [
            "firstname" => new OA\Property(property: "firstname", type: "string", example: "Max"),
            "lastname" => new OA\Property(property: "lastname", type: "string", example: "Mustermann")
        ]
    )]
    #[Assert\Valid]
    public ?CustomerDto $customer = null;

    #[OA\Property(
        description: "Array von Bestellpositionen",
        type: "array",
        items: new OA\Items(ref: "#/components/schemas/OrderPosition")
    )]
    #[Assert\Valid]
    public array $positions = [];

    public function __construct(
        ?string $order_number = null,
        ?string $external_id = null,
        string $channel = "json_import",
        ?string $channel_name = null,
        ?string $status = null,
        ?CustomerDto $customer = null,
        array $positions = []
    ) {
        $this->order_number = $order_number;
        $this->external_id = $external_id;
        $this->channel = $channel;
        $this->channel_name = $channel_name;
        $this->status = $status;
        $this->customer = $customer;
        $this->positions = $positions;
    }
}
