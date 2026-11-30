<?php

namespace App\Enum;

enum IdentityDocumentTypeEnum: string
{
    case NATIONAL_ID = 'national_id';
    case PASSPORT = 'passport';
    case DRIVING_LICENSE = 'driving_license';

    public function label(): string
    {
        return match ($this) {
            self::NATIONAL_ID => 'Carte nationale d’identité',
            self::PASSPORT => 'Passeport',
            self::DRIVING_LICENSE => 'Permis de conduire',
        };
    }
}