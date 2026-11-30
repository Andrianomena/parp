<?php

namespace App\Enum;

enum VisitTypeEnum: string
{
    case AUDIENCE = 'audience';
    case MEETING = 'meeting';
    case DOCUMENT_DELIVERY = 'document_delivery';
    case ADMINISTRATIVE = 'administrative';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::AUDIENCE => 'Audience',
            self::MEETING => 'Réunion',
            self::DOCUMENT_DELIVERY => 'Dépôt ou retrait de documents',
            self::ADMINISTRATIVE => 'Visite administrative',
            self::OTHER => 'Autre',
        };
    }
}
