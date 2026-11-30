<?php

namespace App\Enum;

enum OrganizationTypeEnum: string
{
    case COMPANY = 'company';
    case ASSOCIATION = 'association';
    case POLITICAL_PARTY = 'political_party';
    case NGO = 'ngo';
    case PUBLIC_INSTITUTION = 'public_institution';
    case COOPERATIVE = 'cooperative';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::COMPANY => 'Entreprise',
            self::ASSOCIATION => 'Association',
            self::POLITICAL_PARTY => 'Parti politique',
            self::NGO => 'Organisation non gouvernementale',
            self::PUBLIC_INSTITUTION => 'Institution publique',
            self::COOPERATIVE => 'Coopérative',
            self::OTHER => 'Autre',
        };
    }
}
