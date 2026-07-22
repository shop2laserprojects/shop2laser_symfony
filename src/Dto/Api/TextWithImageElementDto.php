<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "TextWithImageElement",
    description: "Text-mit-Bild-Element für Personalisierung",
    type: "object",
    allOf: [
        new OA\Schema(ref: "#/components/schemas/Element")
    ],
    example: [
        "type" => "text_with_image",
        "text" => "Max Mustermann",
        "font" => "Go Noto Kurrent-Regular",
        "alignment" => "center",
        "icon" => "user-icon"
    ]
)]
class TextWithImageElementDto extends ElementDto
{
    #[OA\Property(
        description: "Der Personalisierungstext",
        type: "string",
        example: "Max Mustermann"
    )]
    public ?string $text = null;

    #[OA\Property(
        description: "Schriftart",
        type: "string",
        default: "Go Noto Kurrent-Regular"
    )]
    public string $font = "Go Noto Kurrent-Regular";

    #[OA\Property(
        description: "Schriftgröße in pt",
        type: "number",
        format: "float",
        minimum: 1,
        maximum: 72,
        default: 12
    )]
    #[Assert\Range(min: 1, max: 72)]
    public float $font_size = 12;

    #[OA\Property(
        description: "Farbe als Hex-Code",
        type: "string",
        pattern: "^[0-9A-Fa-f]{2}$",
        default: "00"
    )]
    #[Assert\Regex(pattern: "/^[0-9A-Fa-f]{2}$/")]
    public string $color = "00";

    #[OA\Property(
        description: "Horizontale Textausrichtung",
        type: "string",
        enum: ["left", "center", "right"],
        default: "center"
    )]
    #[Assert\Choice(choices: ["left", "center", "right"])]
    public string $alignment = "center";

    #[OA\Property(
        description: "Icon-Identifier",
        type: "string",
        example: "user-icon"
    )]
    public ?string $icon = null;

    #[OA\Property(
        description: "SVG-Code",
        type: "string",
        example: "<svg>...</svg>"
    )]
    public ?string $svgcode = null;

    public function __construct(
        ?string $text = null,
        string $font = "Go Noto Kurrent-Regular",
        float $font_size = 12,
        string $color = "00",
        string $alignment = "center",
        ?string $icon = null,
        ?string $svgcode = null,
        ?string $id = null,
        ?string $name = null,
        int $side = 1,
        ?float $width = null,
        ?float $height = null,
        ?float $top = null,
        ?float $border_distance = null
    ) {
        parent::__construct("text_with_image", $id, $name, $side, $width, $height, $top, $border_distance);
        $this->text = $text;
        $this->font = $font;
        $this->font_size = $font_size;
        $this->color = $color;
        $this->alignment = $alignment;
        $this->icon = $icon;
        $this->svgcode = $svgcode;
    }
}
