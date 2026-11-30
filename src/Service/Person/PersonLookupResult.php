<?php

namespace App\Service\Person;

use App\Entity\Person;

/**
 * Résultat immuable d'une recherche d'identité.
 *
 * La personne n'est exposée que lorsque le statut vaut
 * {@see PersonLookupStatus::FOUND} : les endpoints publics ne doivent jamais
 * renvoyer de données personnelles dans les autres cas.
 */
final readonly class PersonLookupResult
{
    private function __construct(
        public PersonLookupStatus $status,
        public ?Person $person = null,
    ) {
    }

    public static function found(Person $person): self
    {
        return new self(PersonLookupStatus::FOUND, $person);
    }

    public static function missing(): self
    {
        return new self(PersonLookupStatus::MISSING);
    }

    public static function mismatch(): self
    {
        return new self(PersonLookupStatus::MISMATCH);
    }

    public static function invalid(): self
    {
        return new self(PersonLookupStatus::INVALID);
    }
}
