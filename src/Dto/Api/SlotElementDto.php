<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: "SlotElement",
    description: "Slot-Element für Personalisierung",
    type: "object",
    allOf: [
        new OA\Schema(ref: "#/components/schemas/Element")
    ],
    example: [
        "type" => "slot",
        "text" => "Slot Text"
    ]
)]
class SlotElementDto extends ElementDto
{
    #[OA\Property(
        description: "Text für den Slot",
        type: "string",
        example: "Slot Text"
    )]
    public ?string $text = null;

    public function __construct(
        ?string $text = null,
        ?string $id = null,
        ?string $name = null,
        int $side = 1,
        ?float $width = null,
        ?float $height = null,
        ?float $top = null,
        ?float $border_distance = null
    ) {
        parent::__construct("slot", $id, $name, $side, $width, $height, $top, $border_distance);
        $this->text = $text;
    }
}
