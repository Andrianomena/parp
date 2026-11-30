<?php
// src/Enum/CircuitTypeEnum.php
namespace App\Enum;

enum CircuitTypeEnum: string
{
    case FAST     = 'fast';
    case STANDARD = 'standard';
    case MAIL     = 'mail';

    public function label(): string
    {
        return match ($this) {
            self::FAST     => 'Circuit rapide',
            self::STANDARD => 'Circuit standard',
            self::MAIL     => 'Circuit courrier',
        };
    }

    /** Explication affichée dans le formulaire. */
    public function help(): string
    {
        return match ($this) {
            self::FAST     => 'Un seul département traite le document.',
            self::STANDARD => 'Plusieurs départements, l\'un après l\'autre.',
            self::MAIL     => 'Adressé d\'abord au Secrétariat Général de la Présidence, qui le fait signer, l\'envoie pour avis ou pour exécution.',
        };
    }
}
