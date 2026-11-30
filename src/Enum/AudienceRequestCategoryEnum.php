<?php

namespace App\Enum;

enum AudienceRequestCategoryEnum: string
{
    case PARTNERSHIP = 'partnership';
    case INVESTMENT = 'investment';
    case ADMINISTRATIVE = 'administrative';
    case SOCIAL = 'social';
    case POLITICAL = 'political';
    case ECONOMIC = 'economic';
    case PROJECT_PRESENTATION = 'project_presentation';
    case REQUEST_FOR_SUPPORT = 'request_for_support';
    case COURTESY = 'courtesy';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PARTNERSHIP => 'Partenariat',
            self::INVESTMENT => 'Investissement',
            self::ADMINISTRATIVE => 'Question administrative',
            self::SOCIAL => 'Affaire sociale',
            self::POLITICAL => 'Affaire politique',
            self::ECONOMIC => 'Affaire économique',
            self::PROJECT_PRESENTATION => 'Présentation de projet',
            self::REQUEST_FOR_SUPPORT => 'Demande d’appui',
            self::COURTESY => 'Visite de courtoisie',
            self::OTHER => 'Autre',
        };
    }
}