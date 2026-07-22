<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "JobListResponse",
    description: "Job-Liste-Response",
    type: "object",
    example: [
        "jobs" => [
            [
                "job_id" => "550e8400-e29b-41d4-a716-446655440000",
                "status" => "completed",
                "filename" => "api-import-2025-01-09.json",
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
                    "errors" => 0
                ]
            ]
        ],
        "total_count" => 150,
        "filtered_count" => 25,
        "limit" => 20,
        "offset" => 0,
        "has_more" => true
    ]
)]
class JobListResponseDto
{
    #[OA\Property(
        description: "Array von Import-Jobs",
        type: "array",
        items: new OA\Items(ref: "#/components/schemas/JobStatusResponse")
    )]
    #[Assert\Valid]
    #[Assert\All([
        new Assert\Type(type: JobStatusResponseDto::class)
    ])]
    public array $jobs;

    #[OA\Property(
        description: "Gesamtanzahl aller Jobs des Benutzers",
        type: "integer",
        example: 150
    )]
    public int $total_count;

    #[OA\Property(
        description: "Anzahl der gefilterten Jobs",
        type: "integer",
        example: 25
    )]
    public int $filtered_count;

    #[OA\Property(
        description: "Anzahl der zurückgegebenen Jobs",
        type: "integer",
        example: 20
    )]
    public int $limit;

    #[OA\Property(
        description: "Anzahl der übersprungenen Jobs",
        type: "integer",
        example: 0
    )]
    public int $offset;

    #[OA\Property(
        description: "Gibt an, ob weitere Jobs verfügbar sind",
        type: "boolean",
        example: true
    )]
    public bool $has_more;

    public function __construct(
        array $jobs,
        int $total_count,
        int $filtered_count,
        int $limit,
        int $offset,
        bool $has_more
    ) {
        $this->jobs = $jobs;
        $this->total_count = $total_count;
        $this->filtered_count = $filtered_count;
        $this->limit = $limit;
        $this->offset = $offset;
        $this->has_more = $has_more;
    }
}
