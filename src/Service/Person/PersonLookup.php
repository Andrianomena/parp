<?php

namespace App\Service\Person;

use App\Repository\PersonRepository;

/**
 * Recherche une identité par numéro de pièce, puis contrôle le nom.
 *
 * Le numéro seul ne suffit pas : toute personne connaissant un CIN pourrait
 * sinon savoir s'il existe. La correspondance exige donc le numéro **et** le
 * nom (comparaison normalisée). En cas de discordance, l'appelant doit
 * renvoyer un message générique, sans révéler les données existantes.
 */
final readonly class PersonLookup
{
    public function __construct(
        private PersonRepository $persons,
        private PersonIdentifierNormalizer $normalizer,
    ) {
    }

    public function lookup(?string $lastName, ?string $identityDocumentNumber): PersonLookupResult
    {
        $number = $this->normalizer->normalizeIdentityDocumentNumber($identityDocumentNumber);

        if ($number === null || $this->normalizer->normalizeName($lastName) === null) {
            return PersonLookupResult::invalid();
        }

        $person = $this->persons->findOneBy(['identityDocumentNumber' => $number]);

        if ($person === null) {
            return PersonLookupResult::missing();
        }

        if (!$this->normalizer->sameName($person->getLastName(), $lastName)) {
            return PersonLookupResult::mismatch();
        }

        return PersonLookupResult::found($person);
    }
}
