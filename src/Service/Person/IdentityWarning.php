<?php

namespace App\Service\Person;

/**
 * Avertissements non bloquants produits lors de la résolution d'identité.
 *
 * Un avertissement signale une donnée qui n'a pas pu être enregistrée sans
 * pour autant empêcher la création de la personne ou de la doléance.
 */
enum IdentityWarning: string
{
    /**
     * Le téléphone fourni appartient déjà à une autre personne : il n'est pas
     * enregistré, mais la personne et la doléance sont bien créées.
     */
    case PHONE_ALREADY_USED = 'phone_already_used';
}
