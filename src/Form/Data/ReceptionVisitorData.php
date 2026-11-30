<?php

namespace App\Form\Data;

use App\Enum\IdentityDocumentTypeEnum;
use Symfony\Component\Validator\Constraints as Assert;

final class ReceptionVisitorData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    public ?string $lastName = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    public ?string $firstName = null;

    #[Assert\NotNull]
    #[Assert\Choice(callback: [self::class, 'documentTypes'])]
    public ?IdentityDocumentTypeEnum $documentType = IdentityDocumentTypeEnum::NATIONAL_ID;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/[A-Za-z0-9]/', message: 'Le numéro doit contenir au moins une lettre ou un chiffre.')]
    public ?string $documentNumber = null;

    public static function documentTypes(): array
    {
        return [IdentityDocumentTypeEnum::NATIONAL_ID, IdentityDocumentTypeEnum::PASSPORT];
    }
}
