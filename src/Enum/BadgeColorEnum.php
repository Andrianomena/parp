<?php

namespace App\Enum;

enum BadgeColorEnum: string
{
    case GREEN = 'green';
    case BLUE = 'blue';
    case RED = 'red';

    public function label(): string
    {
        return match ($this) {
            self::GREEN => 'vert',
            self::BLUE => 'bleu',
            self::RED => 'rouge',
        };
    }
}