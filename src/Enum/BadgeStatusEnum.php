<?php

namespace App\Enum;

enum BadgeStatusEnum: string
{
    case AVAILABLE = 'available';
    case ASSIGNED = 'assigned';
    case LOST = 'lost';
    case INACTIVE = 'inactive';
    case MAINTENANCE = 'maintenance';
    case OUT_OF_SERVICE = 'out_of_service';

    public function label(): string
    {
        return match ($this) {
            self::AVAILABLE => 'Disponible',
            self::ASSIGNED => 'Attribué',
            self::LOST => 'Perdu',
            self::INACTIVE => 'Inactif',
            self::MAINTENANCE => 'En maintenance',
            self::OUT_OF_SERVICE => 'Hors service',
        };
    }
}