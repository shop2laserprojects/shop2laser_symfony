<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "Element",
    description: "Basis-Schema für Personalisierungselemente",
    type: "object",
    discriminator: new OA\Discriminator(
        propertyName: "type",
        mapping: [
            "text" => "TextElement",
            "image" => "ImageElement",
            "text_with_image" => "TextWithImageElement",
            "slot" => "SlotElement",
            "amazon_svg" => "AmazonSvgElement"
        ]
    )
)]
abstract class ElementDto
{
    #[OA\Property(
        description: "Eindeutige Element-ID",
        type: "string",
        example: "el_uniqueid.12345678"
    )]
    public ?string $id = null;

    #[OA\Property(
        description: "Typ des Personalisierungselements",
        type: "string",
        enum: ["text", "image", "text_with_image", "slot", "amazon_svg"],
        example: "text"
    )]
    #[Assert\NotBlank(message: "type ist ein Pflichtfeld")]
    #[Assert\Choice(
        choices: ["text", "image", "text_with_image", "slot", "amazon_svg"],
        message: "Ungültiger Element-Typ. Erlaubt sind: {{ choices }}"
    )]
    public string $type;

    #[OA\Property(
        description: "Name für Element-Matching",
        type: "string",
        example: "text_field_1"
    )]
    public ?string $name = null;

    #[OA\Property(
        description: "Seitennummer",
        type: "integer",
        minimum: 1,
        default: 1,
        example: 1
    )]
    #[Assert\Positive(message: "side muss positiv sein")]
    public int $side = 1;

    #[OA\Property(
        description: "Breite in mm",
        type: "number",
        format: "float",
        minimum: 0,
        example: 100.0
    )]
    #[Assert\PositiveOrZero(message: "width muss 0 oder positiv sein")]
    public ?float $width = null;

    #[OA\Property(
        description: "Höhe in mm",
        type: "number",
        format: "float",
        minimum: 0,
        example: 20.0
    )]
    #[Assert\PositiveOrZero(message: "height muss 0 oder positiv sein")]
    public ?float $height = null;

    #[OA\Property(
        description: "Position von oben in mm",
        type: "number",
        format: "float",
        minimum: 0,
        example: 10.0
    )]
    #[Assert\PositiveOrZero(message: "top muss 0 oder positiv sein")]
    public ?float $top = null;

    #[OA\Property(
        description: "Abstand zum Rand",
        type: "number",
        format: "float",
        minimum: 0,
        example: 2.0
    )]
    #[Assert\PositiveOrZero(message: "border_distance muss 0 oder positiv sein")]
    public ?float $border_distance = null;

    public function __construct(
        string $type,
        ?string $id = null,
        ?string $name = null,
        int $side = 1,
        ?float $width = null,
        ?float $height = null,
        ?float $top = null,
        ?float $border_distance = null
    ) {
        $this->type = $type;
        $this->id = $id;
        $this->name = $name;
        $this->side = $side;
        $this->width = $width;
        $this->height = $height;
        $this->top = $top;
        $this->border_distance = $border_distance;
    }
}
