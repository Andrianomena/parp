<?php

namespace App\Enum;

/**
 * Nature du litige, renseignée par le service instructeur depuis le back-office.
 *
 * Sert au filtrage et, à terme, à la règle métier de non-mélange des objets.
 */
enum TypeLitige: string
{
    case FONCIER = 'foncier';
    case TRAVAIL = 'travail';
    case SOCIAL = 'social';
    case ADMINISTRATION = 'administration';
    case FISCALITE = 'fiscalite';
    case JUSTICE = 'justice';
    case FAMILLE = 'famille';
    case VOIRIE_URBANISME = 'voirie_urbanisme';
    case AUTRE = 'autre';

    public function getLabel(): string
    {
        return match ($this) {
            self::FONCIER => 'Foncier',
            self::TRAVAIL => 'Travail / emploi',
            self::SOCIAL => 'Social / aide sociale',
            self::ADMINISTRATION => 'Administration / service public',
            self::FISCALITE => 'Fiscalité / impôts',
            self::JUSTICE => 'Justice',
            self::FAMILLE => 'Famille',
            self::VOIRIE_URBANISME => 'Voirie / urbanisme',
            self::AUTRE => 'Autre',
        };
    }
}
