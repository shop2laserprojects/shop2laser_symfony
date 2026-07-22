<?php

namespace App\Dto\Api;

use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

#[OA\Schema(
    schema: "Customer",
    description: "Kundendaten für eine Bestellung",
    type: "object",
    example: [
        "firstname" => "Max",
        "lastname" => "Mustermann"
    ]
)]
class CustomerDto
{
    #[OA\Property(
        description: "Vorname des Kunden",
        type: "string",
        maxLength: 255,
        example: "Max"
    )]
    #[Assert\Length(max: 255, maxMessage: "firstname darf maximal 255 Zeichen lang sein")]
    public ?string $firstname = null;

    #[OA\Property(
        description: "Nachname des Kunden",
        type: "string",
        maxLength: 255,
        example: "Mustermann"
    )]
    #[Assert\Length(max: 255, maxMessage: "lastname darf maximal 255 Zeichen lang sein")]
    public ?string $lastname = null;

    public function __construct(?string $firstname = null, ?string $lastname = null)
    {
        $this->firstname = $firstname;
        $this->lastname = $lastname;
    }
}
