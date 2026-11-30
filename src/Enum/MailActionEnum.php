<?php
// src/Enum/MailActionEnum.php
namespace App\Enum;

enum MailActionEnum: string
{
    case SIGN      = 'sign';
    case ADVISORY  = 'advisory';
    case EXECUTION = 'execution';

    public function label(): string
    {
        return match ($this) {
            self::SIGN      => 'Pour signature',
            self::ADVISORY  => 'Pour avis',
            self::EXECUTION => 'Pour exécution',
        };
    }
}
