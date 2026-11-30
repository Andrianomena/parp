<?php

namespace App\Enum;

enum TimeOffTypeEnum: string
{
    case ANNUAL = 'annual';
    case SICK = 'sick';
    case MATERNITY = 'maternity';
    case PATERNITY = 'paternity';
    case SPECIAL = 'special';
    case UNPAID = 'unpaid';

    case PERMISSION_PERSONAL = 'permission_personal';
    case PERMISSION_MEDICAL = 'permission_medical';
    case PERMISSION_OFFICIAL = 'permission_official';

    case ABSENCE_JUSTIFIED = 'absence_justified';
    case ABSENCE_UNJUSTIFIED = 'absence_unjustified';
    case ABSENCE_MISSION = 'absence_mission';

    public function label(): string
    {
        return match ($this) {
            self::ANNUAL => 'Congé annuel',
            self::SICK => 'Congé de maladie',
            self::MATERNITY => 'Congé de maternité',
            self::PATERNITY => 'Congé de paternité',
            self::SPECIAL => 'Congé exceptionnel (événement familial)',
            self::UNPAID => 'Congé sans solde',
            self::PERMISSION_PERSONAL => 'Permission personnelle',
            self::PERMISSION_MEDICAL => 'Permission médicale',
            self::PERMISSION_OFFICIAL => 'Permission administrative',
            self::ABSENCE_JUSTIFIED => 'Absence justifiée',
            self::ABSENCE_UNJUSTIFIED => 'Absence injustifiée',
            self::ABSENCE_MISSION => 'Absence pour mission',
        };
    }

    public function category(): TimeOffCategoryEnum
    {
        return match ($this) {
            self::ANNUAL, self::SICK, self::MATERNITY, self::PATERNITY, self::SPECIAL, self::UNPAID => TimeOffCategoryEnum::LEAVE,
            self::PERMISSION_PERSONAL, self::PERMISSION_MEDICAL, self::PERMISSION_OFFICIAL => TimeOffCategoryEnum::PERMISSION,
            self::ABSENCE_JUSTIFIED, self::ABSENCE_UNJUSTIFIED, self::ABSENCE_MISSION => TimeOffCategoryEnum::ABSENCE,
        };
    }

    /** Couleur Bootstrap utilisée dans le calendrier. */
    public function color(): string
    {
        return match ($this) {
            self::ANNUAL => 'success',
            self::SICK, self::PERMISSION_MEDICAL => 'info',
            self::MATERNITY, self::PATERNITY => 'primary',
            self::SPECIAL, self::PERMISSION_PERSONAL, self::PERMISSION_OFFICIAL => 'warning',
            self::UNPAID, self::ABSENCE_UNJUSTIFIED => 'danger',
            self::ABSENCE_JUSTIFIED, self::ABSENCE_MISSION => 'secondary',
        };
    }
}
