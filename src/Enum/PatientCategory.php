<?php

namespace App\Enum;

/** Catégorie d'un patient, déduite des relations de Employee (jamais stockée). */
enum PatientCategory: string
{
    case EMPLOYEE = 'employee';
    case SPOUSE = 'spouse';
    case CHILD = 'child';

    public function label(): string
    {
        return match ($this) {
            self::EMPLOYEE => 'Employé',
            self::SPOUSE => 'Conjoint(e)',
            self::CHILD => 'Enfant',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::EMPLOYEE => 'primary',
            self::SPOUSE => 'info',
            self::CHILD => 'warning',
        };
    }
}
