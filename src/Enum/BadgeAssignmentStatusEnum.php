<?php

namespace App\Enum;

enum BadgeAssignmentStatusEnum: string
{
    case ASSIGNED = 'assigned';
    case RETURNED = 'returned';
    case LOST = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::ASSIGNED => 'Attribué',
            self::RETURNED => 'Restitué',
            self::LOST => 'Perdu',
        };
    }
}
