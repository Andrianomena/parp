<?php

namespace App\Enum;

enum TimeOffStatusEnum: string
{
    case PENDING = 'pending';
    case PENDING_HR = 'pending_hr';
    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente du supérieur',
            self::PENDING_HR => 'En attente de la GRH',
            self::APPROVED => 'Approuvé',
            self::REJECTED => 'Refusé',
            self::CANCELLED => 'Annulé',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::PENDING_HR => 'info',
            self::APPROVED => 'success',
            self::REJECTED => 'danger',
            self::CANCELLED => 'secondary',
        };
    }

    /**
     * PENDING : validation du supérieur hiérarchique ; PENDING_HR : validation finale par la GRH.
     *
     * @return list<self>
     */
    public static function pendingCases(): array
    {
        return [self::PENDING, self::PENDING_HR];
    }

    /**
     * Statuts qui réservent des jours (demandes en cours ou acceptées).
     *
     * @return list<self>
     */
    public static function activeCases(): array
    {
        return [self::PENDING, self::PENDING_HR, self::APPROVED];
    }
}
