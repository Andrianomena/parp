<?php

namespace App\Enum;

enum AccessScanResultEnum: string
{
    case ACCESS_GRANTED = 'access_granted';
    case ACCESS_DENIED = 'access_denied';
    case UNKNOWN_BADGE = 'unknown_badge';
    case LOST_BADGE = 'lost_badge';
    case BADGE_NOT_ASSIGNED = 'badge_not_assigned';
    case FORMER_EMPLOYEE = 'former_employee';

    public function label(): string
    {
        return match ($this) {
            self::ACCESS_GRANTED => 'Accès autorisé',
            self::ACCESS_DENIED => 'Accès refusé',
            self::UNKNOWN_BADGE => 'Badge inconnu',
            self::LOST_BADGE => 'Badge déclaré perdu',
            self::BADGE_NOT_ASSIGNED => 'Badge non attribué',
            self::FORMER_EMPLOYEE => 'Ne travaille plus à la Présidence',
        };
    }
}
