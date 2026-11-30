<?php

namespace App\Enum;

enum CareerEventTypeEnum: string
{
    case HIRING = 'hiring';
    case PROMOTION = 'promotion';
    case TRANSFER = 'transfer';
    case POSITION_CHANGE = 'position_change';
    case GRADE_CHANGE = 'grade_change';
    case TRAINING = 'training';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::HIRING => 'Recrutement',
            self::PROMOTION => 'Promotion',
            self::TRANSFER => 'Mutation',
            self::POSITION_CHANGE => 'Changement de poste',
            self::GRADE_CHANGE => 'Changement de grade / échelon',
            self::TRAINING => 'Formation',
            self::OTHER => 'Autre',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::HIRING => 'fa-user-plus',
            self::PROMOTION => 'fa-arrow-up-right-dots',
            self::TRANSFER => 'fa-right-left',
            self::POSITION_CHANGE => 'fa-briefcase',
            self::GRADE_CHANGE => 'fa-ranking-star',
            self::TRAINING => 'fa-graduation-cap',
            self::OTHER => 'fa-circle-info',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::HIRING => 'success',
            self::PROMOTION => 'primary',
            self::TRANSFER => 'info',
            self::POSITION_CHANGE => 'warning',
            self::GRADE_CHANGE => 'dark',
            self::TRAINING => 'secondary',
            self::OTHER => 'light',
        };
    }
}
