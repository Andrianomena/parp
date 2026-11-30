<?php

namespace App\Enum;

enum MedicalRole: string
{
    case STANDARD = 'standard';
    case ADMIN = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::STANDARD => 'Assistant du Médecin en chef',
            self::ADMIN => 'Médecin chef',
        };
    }
}