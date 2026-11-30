<?php

namespace App\Enum;

enum AudienceRequestSourceEnum: string
{
    case RECEPTION = 'reception';
    case ONLINE = 'online';
    case EMAIL = 'email';
    case POSTAL = 'postal';
    case PHONE = 'phone';
    case REFERRAL = 'referral';
    case INTERNAL = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::RECEPTION => 'Réception physique',
            self::ONLINE => 'Formulaire en ligne',
            self::EMAIL => 'Courrier électronique',
            self::POSTAL => 'Courrier postal',
            self::PHONE => 'Téléphone',
            self::REFERRAL => 'Recommandation / Transmission',
            self::INTERNAL => 'Transmission interne',
        };
    }
}