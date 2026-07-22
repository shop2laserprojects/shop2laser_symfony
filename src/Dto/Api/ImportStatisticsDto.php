<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "ImportStatistics",
    description: "Statistiken für einen Import-Vorgang",
    type: "object",
    example: [
        "total_processed" => 10,
        "imported" => 8,
        "updated" => 1,
        "skipped" => 1,
        "positions_created" => 12,
        "errors" => 0
    ]
)]
class ImportStatisticsDto
{
    #[OA\Property(
        description: "Gesamtanzahl verarbeiteter Bestellungen",
        type: "integer",
        minimum: 0,
        example: 10
    )]
    #[Assert\PositiveOrZero]
    public int $total_processed;

    #[OA\Property(
        description: "Anzahl neu importierter Bestellungen",
        type: "integer",
        minimum: 0,
        example: 8
    )]
    #[Assert\PositiveOrZero]
    public int $imported;

    #[OA\Property(
        description: "Anzahl aktualisierter Bestellungen",
        type: "integer",
        minimum: 0,
        example: 1
    )]
    #[Assert\PositiveOrZero]
    public int $updated;

    #[OA\Property(
        description: "Anzahl übersprungener Bestellungen",
        type: "integer",
        minimum: 0,
        example: 1
    )]
    #[Assert\PositiveOrZero]
    public int $skipped;

    #[OA\Property(
        description: "Anzahl erstellter Positionen",
        type: "integer",
        minimum: 0,
        example: 12
    )]
    #[Assert\PositiveOrZero]
    public int $positions_created;

    #[OA\Property(
        description: "Anzahl aufgetretener Fehler",
        type: "integer",
        minimum: 0,
        example: 0
    )]
    #[Assert\PositiveOrZero]
    public int $errors;

    public function __construct(
        int $total_processed = 0,
        int $imported = 0,
        int $updated = 0,
        int $skipped = 0,
        int $positions_created = 0,
        int $errors = 0
    ) {
        $this->total_processed = $total_processed;
        $this->imported = $imported;
        $this->updated = $updated;
        $this->skipped = $skipped;
        $this->positions_created = $positions_created;
        $this->errors = $errors;
    }
}
