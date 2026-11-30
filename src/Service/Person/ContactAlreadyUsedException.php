<?php

namespace App\Service\Person;

/**
 * Un contact obligatoire est déjà rattaché à une autre personne.
 *
 * L'email est bloquant : `person.email` est UNIQUE et le parcours public doit
 * demander une correction plutôt que d'enregistrer une identité sans email.
 * Le téléphone, lui, est traité comme un simple avertissement.
 */
final class ContactAlreadyUsedException extends \RuntimeException
{
    private function __construct(
        public readonly string $field,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function email(): self
    {
        return new self(
            'email',
            'Cette adresse e-mail est déjà utilisée par une autre personne. Modifiez-la ou laissez ce champ vide.',
        );
    }
}
