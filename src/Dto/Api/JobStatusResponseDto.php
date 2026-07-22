<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "JobStatusResponse",
    description: "Job-Status-Response",
    type: "object",
    example: [
        "job_id" => "550e8400-e29b-41d4-a716-446655440000",
        "status" => "completed",
        "filename" => "orders_import_20250109.json",
        "import_strategy" => "replace",
        "created_at" => "2025-01-09T13:20:00Z",
        "started_at" => "2025-01-09T13:20:30Z",
        "completed_at" => "2025-01-09T13:22:15Z",
        "error_message" => null,
        "import_stats" => [
            "total_processed" => 50,
            "imported" => 45,
            "updated" => 3,
            "skipped" => 2,
            "positions_created" => 68,
            "errors" => 0
        ]
    ]
)]
class JobStatusResponseDto
{
    #[OA\Property(
        description: "UUID des Import-Jobs",
        type: "string",
        format: "uuid",
        example: "550e8400-e29b-41d4-a716-446655440000"
    )]
    public string $job_id;

    #[OA\Property(
        description: "Status des Import-Jobs",
        type: "string",
        enum: ["pending", "running", "completed", "failed"],
        example: "completed"
    )]
    #[Assert\Choice(choices: ["pending", "running", "completed", "failed"])]
    public string $status;

    #[OA\Property(
        description: "Name der Import-Datei",
        type: "string",
        example: "orders_import_20250109.json"
    )]
    public string $filename;

    #[OA\Property(
        description: "Import-Strategie",
        type: "string",
        enum: ["replace", "skip"],
        example: "replace"
    )]
    #[Assert\Choice(choices: ["replace", "skip"])]
    public string $import_strategy;

    #[OA\Property(
        description: "Erstellungszeitpunkt (ISO-8601)",
        type: "string",
        format: "date-time",
        example: "2025-01-09T13:20:00Z"
    )]
    public string $created_at;

    #[OA\Property(
        description: "Startzeitpunkt (ISO-8601)",
        type: "string",
        format: "date-time",
        nullable: true,
        example: "2025-01-09T13:20:30Z"
    )]
    public ?string $started_at = null;

    #[OA\Property(
        description: "Abschlusszeitpunkt (ISO-8601)",
        type: "string",
        format: "date-time",
        nullable: true,
        example: "2025-01-09T13:22:15Z"
    )]
    public ?string $completed_at = null;

    #[OA\Property(
        description: "Fehlermeldung bei fehlgeschlagenem Import",
        type: "string",
        nullable: true,
        example: "Database connection failed"
    )]
    public ?string $error_message = null;

    #[OA\Property(
        description: "Import-Statistiken",
        ref: "#/components/schemas/ImportStatistics",
        nullable: true
    )]
    #[Assert\Valid]
    public ?ImportStatisticsDto $import_stats = null;

    public function __construct(
        string $job_id,
        string $status,
        string $filename,
        string $import_strategy,
        string $created_at,
        ?string $started_at = null,
        ?string $completed_at = null,
        ?string $error_message = null,
        ?ImportStatisticsDto $import_stats = null
    ) {
        $this->job_id = $job_id;
        $this->status = $status;
        $this->filename = $filename;
        $this->import_strategy = $import_strategy;
        $this->created_at = $created_at;
        $this->started_at = $started_at;
        $this->completed_at = $completed_at;
        $this->error_message = $error_message;
        $this->import_stats = $import_stats;
    }
}
