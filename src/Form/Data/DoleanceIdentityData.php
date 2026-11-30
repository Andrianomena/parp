<?php

namespace App\Form\Data;

use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Service\Person\IdentityData;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Validator\Constraints as Assert;

final class DoleanceIdentityData
{
    #[Assert\NotBlank(message: 'Le nom est requis.')]
    #[Assert\Length(
        max: 60,
        maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.'
    )]
    public ?string $lastName = null;

    #[Assert\Length(
        max: 60,
        maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.'
    )]
    public ?string $firstName = null;

    public ?GenderEnum $gender = null;

    #[Context([DateTimeNormalizer::FORMAT_KEY => 'Y-m-d'])]
    #[Assert\LessThanOrEqual(
        'today',
        message: 'La date de naissance ne peut pas être dans le futur.'
    )]
    public ?\DateTimeImmutable $birthDate = null;

    #[Assert\Length(max: 60)]
    public ?string $birthPlace = null;

    public ?IdentityDocumentTypeEnum $identityDocumentType =
        IdentityDocumentTypeEnum::NATIONAL_ID;

    #[Assert\NotBlank(message: 'Le numéro de pièce d’identité est requis.')]
    #[Assert\Length(max: 100)]
    public ?string $identityDocumentNumber = null;

    #[Context([DateTimeNormalizer::FORMAT_KEY => 'Y-m-d'])]
    public ?\DateTimeImmutable $identityDocumentDate = null;

    #[Assert\Length(max: 100)]
    public ?string $identityDocumentPlace = null;

    #[Context([DateTimeNormalizer::FORMAT_KEY => 'Y-m-d'])]
    public ?\DateTimeImmutable $identityDocumentExpiryDate = null;

    #[Assert\Length(max: 150)]
    public ?string $identityDocumentIssuingAuthority = null;

    #[Assert\Email(message: 'L’adresse e-mail n’est pas valide.')]
    #[Assert\Length(max: 140)]
    public ?string $email = null;

    #[Assert\Length(max: 30)]
    public ?string $phone = null;

    #[Assert\Length(max: 200)]
    public ?string $address = null;

    /**
     * Projection vers le service de gestion des identités.
     */
    public function toIdentityData(): IdentityData
    {
        return new IdentityData(
            lastName: trim((string) $this->lastName),
            identityDocumentNumber: trim(
                (string) $this->identityDocumentNumber
            ),
            firstName: $this->firstName,
            gender: $this->gender,
            birthDate: $this->birthDate,
            birthPlace: $this->birthPlace,
            identityDocumentType: $this->identityDocumentType
                ?? IdentityDocumentTypeEnum::NATIONAL_ID,
            identityDocumentDate: $this->identityDocumentDate,
            identityDocumentPlace: $this->identityDocumentPlace,
            identityDocumentExpiryDate: $this->identityDocumentExpiryDate,
            identityDocumentIssuingAuthority:
                $this->identityDocumentIssuingAuthority,
            email: $this->email,
            phone: $this->phone,
            address: $this->address,
        );
    }
}
