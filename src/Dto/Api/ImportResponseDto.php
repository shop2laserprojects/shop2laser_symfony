<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "ImportResponse",
    description: "Erfolgreiche Import-Response (Synchron)",
    type: "object",
    example: [
        "success" => true,
        "statistics" => [
            "total_processed" => 10,
            "imported" => 8,
            "updated" => 1,
            "skipped" => 1,
            "positions_created" => 12,
            "errors" => 0
        ],
        "warnings" => [
            "Product with SKU 'test-sku' has no personalization template"
        ]
    ]
)]
class ImportResponseDto
{
    #[OA\Property(
        description: "Import erfolgreich",
        type: "boolean",
        example: true
    )]
    #[Assert\Type(type: "boolean")]
    public bool $success;

    #[OA\Property(
        description: "Import-Statistiken",
        type: "object",
        properties: [
            "total_processed" => new OA\Property(property: "total_processed", type: "integer", example: 10),
            "imported" => new OA\Property(property: "imported", type: "integer", example: 8),
            "updated" => new OA\Property(property: "updated", type: "integer", example: 1),
            "skipped" => new OA\Property(property: "skipped", type: "integer", example: 1),
            "positions_created" => new OA\Property(property: "positions_created", type: "integer", example: 12),
            "errors" => new OA\Property(property: "errors", type: "integer", example: 0)
        ]
    )]
    #[Assert\Valid]
    public ImportStatisticsDto $statistics;

    #[OA\Property(
        description: "Warnungen während des Imports",
        type: "array",
        items: new OA\Items(type: "string")
    )]
    public array $warnings = [];

    public function __construct(
        bool $success,
        ImportStatisticsDto $statistics,
        array $warnings = []
    ) {
        $this->success = $success;
        $this->statistics = $statistics;
        $this->warnings = $warnings;
    }
}
