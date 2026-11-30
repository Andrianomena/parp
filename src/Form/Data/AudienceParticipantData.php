<?php

namespace App\Form\Data;

use App\Enum\IdentityDocumentTypeEnum;

final class AudienceParticipantData
{
    public string $mode = 'existing';

    public ?int $personId = null;

    public ?string $personLabel = null;

    public ?string $lastName = null;

    public ?string $firstName = null;

    public ?IdentityDocumentTypeEnum $documentType = null;

    public ?string $documentNumber = null;

    public ?string $role = null;

    public ?string $notes = null;
}
