<?php

namespace App\Service\Person;

/**
 * Le numéro de pièce existe déjà, mais le nom fourni ne correspond pas.
 *
 * L'appelant public doit afficher un message générique : révéler le nom
 * stocké permettrait d'énumérer les personnes du référentiel.
 */
final class IdentityMismatchException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Les informations d’identité fournies ne permettent pas de retrouver la personne.');
    }
}
