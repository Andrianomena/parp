<?php
// src/Enum/DocumentStatusEnum.php
namespace App\Enum;

enum DocumentStatusEnum: string
{
    case DRAFT      = 'draft';
    case IN_CIRCUIT = 'in_circuit';
    case VALIDATED  = 'validated';
    case REJECTED   = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT      => 'Brouillon',
            self::IN_CIRCUIT => 'En circuit',
            self::VALIDATED  => 'Approuvé',
            self::REJECTED   => 'Rejeté',
        };
    }
}
