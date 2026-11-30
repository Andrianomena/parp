<?php

namespace App\Service\Person;

/**
 * Résultat d'une recherche d'identité publique.
 */
enum PersonLookupStatus
{
    /** Le numéro existe et le nom saisi correspond. */
    case FOUND;

    /** Le numéro est inconnu : une nouvelle personne peut être créée. */
    case MISSING;

    /** Le numéro existe mais le nom saisi ne correspond pas. */
    case MISMATCH;

    /** Le nom ou le numéro est vide/invalide. */
    case INVALID;
}
