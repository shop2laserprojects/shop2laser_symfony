<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "OrderPosition",
    description: "Schema für eine Bestellposition",
    type: "object",
    example: [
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
            ]
        ]
    ]
)]
class OrderPositionDto
{
    #[OA\Property(
        description: "Produkt-SKU (alternativ zu channel + external_product_id)",
        type: "string",
        maxLength: 255,
        example: "kugelschreiber-123"
    )]
    #[Assert\Length(max: 255, maxMessage: "sku darf maximal 255 Zeichen lang sein")]
    public ?string $sku = null;

    #[OA\Property(
        description: "Vertriebskanal für externe Produkt-ID",
        type: "string",
        enum: ["json_import", "shopify", "etsy", "amazon", "ebay", "jtl", "sap", "billbee", "shopware", "woocommerce"],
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
    public ?string $channel = null;

    #[OA\Property(
        description: "Externe Produkt-ID (mit channel kombiniert)",
        type: "string",
        maxLength: 255,
        example: "PROD-456"
    )]
    #[Assert\Length(max: 255, maxMessage: "external_product_id darf maximal 255 Zeichen lang sein")]
    public ?string $external_product_id = null;

    #[OA\Property(
        description: "Titel der Position",
        type: "string",
        maxLength: 255,
        example: "Premium Kugelschreiber"
    )]
    #[Assert\Length(max: 255, maxMessage: "title darf maximal 255 Zeichen lang sein")]
    public ?string $title = null;

    #[OA\Property(
        description: "Preis der Position",
        type: "number",
        format: "float",
        minimum: 0,
        example: 19.99
    )]
    #[Assert\PositiveOrZero(message: "price muss 0 oder positiv sein")]
    public ?float $price = null;

    #[OA\Property(
        description: "Externe Referenz für die Position",
        type: "string",
        maxLength: 255,
        example: "line_item_230_1"
    )]
    #[Assert\Length(max: 255, maxMessage: "external_reference darf maximal 255 Zeichen lang sein")]
    public ?string $external_reference = null;

    #[OA\Property(
        description: "Anzahl der Seiten",
        type: "integer",
        minimum: 1,
        default: 1,
        example: 1
    )]
    #[Assert\Positive(message: "sides muss positiv sein")]
    public int $sides = 1;

    #[OA\Property(
        description: "Array von Personalisierungselementen",
        type: "array",
        items: new OA\Items(ref: "#/components/schemas/Element")
    )]
    #[Assert\Valid]
    public array $elements = [];

    public function __construct(
        ?string $sku = null,
        ?string $channel = null,
        ?string $external_product_id = null,
        ?string $title = null,
        ?float $price = null,
        ?string $external_reference = null,
        int $sides = 1,
        array $elements = []
    ) {
        $this->sku = $sku;
        $this->channel = $channel;
        $this->external_product_id = $external_product_id;
        $this->title = $title;
        $this->price = $price;
        $this->external_reference = $external_reference;
        $this->sides = $sides;
        $this->elements = $elements;
    }

    #[Assert\IsTrue(message: "Entweder 'sku' oder 'channel' + 'external_product_id' muss angegeben werden")]
    public function isValidProductIdentification(): bool
    {
        return !empty($this->sku) || (!empty($this->channel) && !empty($this->external_product_id));
    }
}
