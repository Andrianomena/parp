<?php

namespace App\Enum;

/** Civil ou militaire : s'applique à toute personne (employé, conjoint, enfant...). */
enum PersonTypeEnum: string
{
    case CIVIL = 'civil';
    case MILITARY = 'military';

    public function label(): string
    {
        return match ($this) {
            self::CIVIL => 'Civil',
            self::MILITARY => 'Militaire',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::CIVIL => 'secondary',
            self::MILITARY => 'success',
        };
    }
}
