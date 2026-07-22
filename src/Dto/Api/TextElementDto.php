<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "TextElement",
    description: "Text-Element für Personalisierung",
    type: "object",
    allOf: [
        new OA\Schema(ref: "#/components/schemas/Element")
    ],
    example: [
        "type" => "text",
        "text" => "Max Mustermann",
        "font" => "Go Noto Kurrent-Regular",
        "font_size" => 12,
        "color" => "00",
        "alignment" => "center"
    ]
)]
class TextElementDto extends ElementDto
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
        default: "Go Noto Kurrent-Regular",
        example: "Go Noto Kurrent-Regular"
    )]
    public string $font = "Go Noto Kurrent-Regular";

    #[OA\Property(
        description: "Schriftgröße in pt",
        type: "number",
        format: "float",
        minimum: 1,
        maximum: 72,
        default: 12,
        example: 12
    )]
    #[Assert\Range(min: 1, max: 72, notInRangeMessage: "font_size muss zwischen {{ min }} und {{ max }} liegen")]
    public float $font_size = 12;

    #[OA\Property(
        description: "Farbe als Hex-Code (2 Zeichen)",
        type: "string",
        pattern: "^[0-9A-Fa-f]{2}$",
        default: "00",
        example: "00"
    )]
    #[Assert\Regex(pattern: "/^[0-9A-Fa-f]{2}$/", message: "color muss ein 2-stelliger Hex-Code sein")]
    public string $color = "00";

    #[OA\Property(
        description: "Horizontale Textausrichtung",
        type: "string",
        enum: ["left", "center", "right"],
        default: "center",
        example: "center"
    )]
    #[Assert\Choice(
        choices: ["left", "center", "right"],
        message: "Ungültige Ausrichtung. Erlaubt sind: {{ choices }}"
    )]
    public string $alignment = "center";

    #[OA\Property(
        description: "Vertikale Ausrichtung",
        type: "string",
        enum: ["top", "middle", "bottom"],
        example: "middle"
    )]
    #[Assert\Choice(
        choices: ["top", "middle", "bottom"],
        message: "Ungültige vertikale Ausrichtung. Erlaubt sind: {{ choices }}"
    )]
    public ?string $vertical_alignment = null;

    #[OA\Property(
        description: "Maximale Anzahl Zeichen",
        type: "integer",
        minimum: 1,
        example: 50
    )]
    #[Assert\Positive(message: "max_chars muss positiv sein")]
    public ?int $max_chars = null;

    public function __construct(
        ?string $text = null,
        string $font = "Go Noto Kurrent-Regular",
        float $font_size = 12,
        string $color = "00",
        string $alignment = "center",
        ?string $vertical_alignment = null,
        ?int $max_chars = null,
        ?string $id = null,
        ?string $name = null,
        int $side = 1,
        ?float $width = null,
        ?float $height = null,
        ?float $top = null,
        ?float $border_distance = null
    ) {
        parent::__construct("text", $id, $name, $side, $width, $height, $top, $border_distance);
        $this->text = $text;
        $this->font = $font;
        $this->font_size = $font_size;
        $this->color = $color;
        $this->alignment = $alignment;
        $this->vertical_alignment = $vertical_alignment;
        $this->max_chars = $max_chars;
    }
}
