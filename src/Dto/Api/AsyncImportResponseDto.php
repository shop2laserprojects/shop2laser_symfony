<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "AsyncImportResponse",
    description: "Asynchrone Import-Response",
    type: "object",
    example: [
        "job_id" => "550e8400-e29b-41d4-a716-446655440000",
        "status" => "pending",
        "status_url" => "/api/order/import/status/550e8400-e29b-41d4-a716-446655440000",
        "message" => "Import job created successfully. Processing 50 orders..."
    ]
)]
class AsyncImportResponseDto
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
        example: "pending"
    )]
    #[Assert\Choice(choices: ["pending", "running", "completed", "failed"])]
    public string $status;

    #[OA\Property(
        description: "URL zum Abrufen des Job-Status",
        type: "string",
        format: "uri",
        example: "/api/order/import/status/550e8400-e29b-41d4-a716-446655440000"
    )]
    public string $status_url;

    #[OA\Property(
        description: "Statusnachricht",
        type: "string",
        example: "Import job created successfully. Processing 50 orders..."
    )]
    public string $message;

    public function __construct(
        string $job_id,
        string $status,
        string $status_url,
        string $message
    ) {
        $this->job_id = $job_id;
        $this->status = $status;
        $this->status_url = $status_url;
        $this->message = $message;
    }
}
