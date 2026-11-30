<?php

namespace App\Form\Data;

use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;

/** Données conservées en session entre les étapes du dépôt public. */
final class PublicAudienceFlowData
{
    public string $currentStep = 'requester';

    public DoleanceIdentityData $identity;

    public ?string $requesterKind = null;

    public ?string $organizationName = null;

    public ?string $organizationLabel = null;

    public ?int $numberOfPeople = null;

    public ?string $subject = null;

    public ?string $description = null;

    public ?AudienceRequestCategoryEnum $category = null;

    public ?\DateTimeImmutable $requestedDate = null;

    public ?AudienceRecipientTypeEnum $recipientType = null;

    public ?int $recipientVipId = null;

    public ?int $recipientDepartmentId = null;

    public ?string $recipientLabel = null;

    /** @var list<AudienceStoredFile> */
    public array $documents = [];

    public function __construct()
    {
        $this->identity = new DoleanceIdentityData();
    }
}
