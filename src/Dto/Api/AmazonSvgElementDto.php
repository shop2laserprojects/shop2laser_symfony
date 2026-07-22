<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "AmazonSvgElement",
    description: "Amazon SVG Element für Personalisierung mit vorkonvertiertem SVG-Inhalt",
    type: "object",
    allOf: [
        new OA\Schema(ref: "#/components/schemas/Element")
    ],
    example: [
        "type" => "amazon_svg",
        "svg_content" => "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 100 50\">...</svg>",
        "svg_filename" => "custom_design_123.svg",
        "padding_percent" => 5.0,
        "color" => "00"
    ]
)]
class AmazonSvgElementDto extends ElementDto
{
    #[OA\Property(
        description: "SVG-Inhalt (konvertiert, mit Pfaden statt Text)",
        type: "string",
        example: "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 100 50\"><path d=\"M10 10 L90 10 L90 40 L10 40 Z\"/></svg>"
    )]
    #[Assert\NotBlank(message: "svg_content ist ein Pflichtfeld für amazon_svg Elemente")]
    public ?string $svg_content = null;

    #[OA\Property(
        description: "Optionaler Dateiname der ursprünglichen SVG-Datei",
        type: "string",
        example: "custom_design_123.svg"
    )]
    public ?string $svg_filename = null;

    #[OA\Property(
        description: "Padding/Skalierung in Prozent (0 = kein Padding, 10 = 10% Padding)",
        type: "number",
        format: "float",
        minimum: 0,
        maximum: 50,
        default: 0,
        example: 5.0
    )]
    #[Assert\Range(
        min: 0, 
        max: 50, 
        notInRangeMessage: "padding_percent muss zwischen {{ min }} und {{ max }} liegen"
    )]
    public float $padding_percent = 0;

    #[OA\Property(
        description: "Farbe als Hex-Code (2 Zeichen) - optional für amazon_svg",
        type: "string",
        pattern: "^[0-9A-Fa-f]{2}$",
        example: "00"
    )]
    #[Assert\Regex(
        pattern: "/^[0-9A-Fa-f]{2}$/", 
        message: "color muss ein 2-stelliger Hex-Code sein"
    )]
    public ?string $color = null;

    public function __construct(
        ?string $svg_content = null,
        ?string $svg_filename = null,
        float $padding_percent = 0,
        ?string $color = null,
        ?string $id = null,
        ?string $name = null,
        int $side = 1,
        ?float $width = null,
        ?float $height = null,
        ?float $top = null,
        ?float $border_distance = null
    ) {
        parent::__construct("amazon_svg", $id, $name, $side, $width, $height, $top, $border_distance);
        $this->svg_content = $svg_content;
        $this->svg_filename = $svg_filename;
        $this->padding_percent = $padding_percent;
        $this->color = $color;
    }
}
