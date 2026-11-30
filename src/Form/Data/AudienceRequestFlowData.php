<?php

namespace App\Form\Data;

use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Enum\OrganizationTypeEnum;

final class AudienceRequestFlowData
{
    public string $currentStep = 'requester';

    public ?string $requesterKind = null;

    public string $personMode = 'existing';

    public ?int $requesterId = null;

    public ?string $requesterLabel = null;

    public ?string $lastName = null;

    public ?string $firstName = null;

    public ?IdentityDocumentTypeEnum $documentType = null;

    public ?string $documentNumber = null;

    public ?string $email = null;

    public ?string $phone = null;

    public string $organizationMode = 'existing';

    public ?int $organizationId = null;

    public ?string $organizationLabel = null;

    public ?string $organizationName = null;

    public ?OrganizationTypeEnum $organizationType = null;

    public string $representativeMode = 'existing';

    public ?int $representativeId = null;

    public ?string $representativeLabel = null;

    public ?string $representativeLastName = null;

    public ?string $representativeFirstName = null;

    public ?IdentityDocumentTypeEnum $representativeDocumentType = null;

    public ?string $representativeDocumentNumber = null;

    public ?string $subject = null;

    public ?string $description = null;

    public ?AudienceRequestCategoryEnum $category = null;

    public ?\DateTimeImmutable $requestedDate = null;

    public ?string $meetingMode = null;

    public ?string $location = null;

    public ?int $durationMinutes = null;

    public ?AudienceRecipientTypeEnum $recipientType = null;

    public ?int $recipientVipId = null;

    public ?int $recipientEmployeeId = null;

    public ?int $recipientDepartmentId = null;

    public ?string $recipientLabel = null;

    /** @var list<AudienceParticipantData> */
    public array $participants = [];

    /** @var list<AudienceStoredFile> */
    public array $documents = [];

    public function addParticipant(AudienceParticipantData $participant): void
    {
        $this->participants[] = $participant;
    }

    public function removeParticipant(AudienceParticipantData $participant): void
    {
        $this->participants = array_values(array_filter(
            $this->participants,
            static fn (AudienceParticipantData $item): bool => $item !== $participant,
        ));
    }
}
