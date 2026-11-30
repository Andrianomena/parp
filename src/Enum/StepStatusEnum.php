<?php
// src/Enum/StepStatusEnum.php
namespace App\Enum;

enum StepStatusEnum: string
{
    case PENDING   = 'pending';
    case VALIDATED = 'validated';
    case REJECTED  = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PENDING   => 'En attente',
            self::VALIDATED => 'Approuvée',
            self::REJECTED  => 'Rejetée',
        };
    }
}
