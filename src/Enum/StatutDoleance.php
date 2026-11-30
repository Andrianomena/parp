<?php

namespace App\Enum;

enum StatutDoleance: string
{
    case SOUMISE = 'soumise';
    case EN_COURS_ETUDE = 'en_cours_etude';
    case ATTENTE_PIECES = 'attente_pieces';
    case TRAITEE = 'traitee';
    case REJETEE = 'rejetee';

    public function getLabel(): string
    {
        return match ($this) {
            self::SOUMISE => 'Nouvelle doléance soumise',
            self::EN_COURS_ETUDE => 'En cours d\'étude',
            self::ATTENTE_PIECES => 'En attente de pièces',
            self::TRAITEE => 'Traitée',
            self::REJETEE => 'Rejetée',
        };
    }

    public function getBadgeClass(): string
    {
        return match ($this) {
            self::SOUMISE => 'text-bg-primary',
            self::EN_COURS_ETUDE => 'text-bg-info',
            self::ATTENTE_PIECES => 'text-bg-warning',
            self::TRAITEE => 'text-bg-success',
            self::REJETEE => 'text-bg-danger',
        };
    }

    /**
     * Libellé court destiné au plaignant dans la chronologie publique.
     *
     * Distinct de getLabel(), qui reste le vocabulaire de traitement interne.
     */
    public function getPublicTitle(): string
    {
        return match ($this) {
            self::SOUMISE => 'Dossier enregistré',
            self::EN_COURS_ETUDE => 'Étude en cours',
            self::ATTENTE_PIECES => 'Pièces complémentaires demandées',
            self::TRAITEE => 'Dossier traité',
            self::REJETEE => 'Dossier rejeté',
        };
    }

    /**
     * Message explicatif affiché au plaignant pour cette étape.
     *
     * Aucun commentaire interne ni nom d'agent n'est exposé ici.
     */
    public function getPublicDescription(): string
    {
        return match ($this) {
            self::SOUMISE => 'Votre doléance a bien été enregistrée.',
            self::EN_COURS_ETUDE => 'Votre dossier est en cours d\'étude par le service compétent.',
            self::ATTENTE_PIECES => 'Le service compétent a demandé des pièces complémentaires pour poursuivre l\'étude de votre dossier.',
            self::TRAITEE => 'Votre dossier a été traité par le service compétent.',
            self::REJETEE => 'Votre dossier a été clôturé par un rejet. Contactez le service compétent pour en connaître les motifs.',
        };
    }
}
