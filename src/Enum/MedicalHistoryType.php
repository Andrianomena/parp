<?php

namespace App\Enum;

enum MedicalHistoryType: string
{
    case PATHOLOGY = 'pathology';
    case ALLERGY = 'allergy';
    case SURGICAL = 'surgical';
    case FAMILY = 'family';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PATHOLOGY => 'Pathologie',
            self::ALLERGY => 'Allergie',
            self::SURGICAL => 'Antécédent chirurgical',
            self::FAMILY => 'Antécédent familial',
            self::OTHER => 'Autre',
        };
    }
}
