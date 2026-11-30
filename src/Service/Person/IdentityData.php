<?php

namespace App\Service\Person;

use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;

/**
 * Données d'identité saisies pour une personne physique.
 *
 * Le numéro de pièce est obligatoire : il constitue la clé métier utilisée
 * par {@see PersonResolver} pour retrouver une personne existante ou en créer
 * une nouvelle.
 */
final readonly class IdentityData
{
    public function __construct(
        public string $lastName,
        public string $identityDocumentNumber,
        public ?string $firstName = null,
        public ?GenderEnum $gender = null,
        public ?\DateTimeImmutable $birthDate = null,
        public ?string $birthPlace = null,
        public ?IdentityDocumentTypeEnum $identityDocumentType = null,
        public ?\DateTimeImmutable $identityDocumentDate = null,
        public ?string $identityDocumentPlace = null,
        public ?\DateTimeImmutable $identityDocumentExpiryDate = null,
        public ?string $identityDocumentIssuingAuthority = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $address = null,
    ) {
    }
}
