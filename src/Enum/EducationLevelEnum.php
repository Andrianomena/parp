<?php

namespace App\Enum;

enum EducationLevelEnum: string
{
    case NONE = 'none';
    case CEPE = 'cepe';
    case BEPC = 'bepc';
    case BAC = 'bac';
    case BAC_1 = 'bac_1';
    case BAC_2 = 'bac_2';
    case BAC_3 = 'bac_3';
    case BAC_4 = 'bac_4';
    case BAC_5 = 'bac_5';
    case LICENCE = 'licence';
    case MASTER = 'master';
    case DOCTORATE = 'doctorate';
    case PROFESSOR = 'professor';

    public function label(): string
    {
        return match ($this) {
            self::NONE => 'Aucun',
            self::CEPE => 'CEPE',
            self::BEPC => 'BEPC',
            self::BAC => 'Baccalauréat',
            self::BAC_1 => 'Bac +1',
            self::BAC_2 => 'Bac +2',
            self::BAC_3 => 'Bac +3',
            self::BAC_4 => 'Bac +4',
            self::BAC_5 => 'Bac +5',
            self::LICENCE => 'Licence',
            self::MASTER => 'Master',
            self::DOCTORATE => 'Doctorat',
            self::PROFESSOR => 'Professeur',
        };
    }
}