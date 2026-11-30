<?php

namespace App\Enum;

enum AudienceRecipientTypeEnum: string
{
    case VIP = 'vip';
    case DEPARTMENT = 'department';
    case EMPLOYEE = 'employee';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::VIP => 'VIP',
            self::DEPARTMENT => 'Département',
            self::EMPLOYEE => 'Employé',
            self::OTHER => 'Destinataire libre',
        };
    }
}
