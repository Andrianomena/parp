<?php

namespace App\Enum;

/**
 * Types de documents de la GED.
 * La valeur (ex. « incoming_mail ») est celle enregistrée dans la colonne document.type.
 */
enum DocumentTypeEnum: string
{
    case INCOMING_MAIL = 'incoming_mail';
    case OUTGOING_MAIL = 'outgoing_mail';
    case NOTE = 'note';
    case REPORT = 'report';
    case DECISION = 'decision';
    case CONTRACT = 'contract';
    case INVOICE = 'invoice';
    case MINUTES = 'minutes';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::INCOMING_MAIL => 'Courrier entrant',
            self::OUTGOING_MAIL => 'Courrier sortant',
            self::NOTE => 'Note de service',
            self::REPORT => 'Rapport',
            self::DECISION => 'Décision / Arrêté',
            self::CONTRACT => 'Contrat / Convention',
            self::INVOICE => 'Facture / Pièce comptable',
            self::MINUTES => 'Procès-verbal',
            self::OTHER => 'Autre',
        };
    }

    /**
     * Liste pour les formulaires et les filtres : valeur => libellé.
     *
     * @return array<string, string>
     */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::cases() as $case) {
            $choices[$case->value] = $case->label();
        }

        return $choices;
    }

    /**
     * Libellé à partir de la valeur stockée en base (tolère une valeur vide ou inconnue).
     */
    public static function labelOf(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return self::tryFrom($value)?->label() ?? $value;
    }

    /**
     * Libellé complet : « Autre — Note verbale » quand le type « Autre » est précisé.
     */
    public static function fullLabel(?string $value, ?string $other): string
    {
        $other = trim((string) $other);

        return $value === self::OTHER->value && $other !== '' ? self::OTHER->label().' — '.$other : self::labelOf($value);
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && self::tryFrom($value) !== null;
    }
}
