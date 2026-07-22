<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: "ImageElement",
    description: "Bild-Element für Personalisierung",
    type: "object",
    allOf: [
        new OA\Schema(ref: "#/components/schemas/Element")
    ],
    example: [
        "type" => "image",
        "icon" => "user-icon",
        "svgcode" => "<svg>...</svg>"
    ]
)]
class ImageElementDto extends ElementDto
{
    #[OA\Property(
        description: "Icon-Identifier oder Pfad",
        type: "string",
        example: "user-icon"
    )]
    public ?string $icon = null;

    #[OA\Property(
        description: "SVG-Code direkt als String",
        type: "string",
        example: "<svg>...</svg>"
    )]
    public ?string $svgcode = null;

    public function __construct(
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
        parent::__construct("image", $id, $name, $side, $width, $height, $top, $border_distance);
        $this->icon = $icon;
        $this->svgcode = $svgcode;
    }
}
