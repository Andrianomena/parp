<?php

namespace App\Service\Person;

use App\Entity\Person;

/**
 * Résultat de la résolution d'identité.
 *
 * La personne retenue est toujours exploitable ; les avertissements décrivent
 * les champs qui n'ont pas pu être enregistrés (par exemple un téléphone déjà
 * utilisé par quelqu'un d'autre).
 */
final readonly class IdentityResolution
{
    /**
     * @param list<IdentityWarning> $warnings
     */
    public function __construct(
        public Person $person,
        public array $warnings = [],
    ) {
    }
}
