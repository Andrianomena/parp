<?php

namespace App\Enum;

enum VisitStatusEnum: string
{
    case SCHEDULED = 'scheduled';
    case POSTPONED = 'postponed';
    case CHECKED_IN = 'checked_in';
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';
    case NO_SHOW = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::SCHEDULED => 'Planifiée',
            self::POSTPONED => 'Reportée',
            self::CHECKED_IN => 'Arrivée enregistrée',
            self::IN_PROGRESS => 'En cours',
            self::COMPLETED => 'Terminée',
            self::CANCELLED => 'Annulée',
            self::NO_SHOW => 'Visiteur absent',
        };
    }
}