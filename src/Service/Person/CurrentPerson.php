<?php

namespace App\Service\Person;

use App\Entity\Person;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Résout la personne associée au compte connecté.
 *
 * Centralise l'accès au token de sécurité pour que les contrôleurs n'aient pas
 * à recopier la vérification `User` / `Employee`.
 */
final readonly class CurrentPerson
{
    public function __construct(
        private Security $security,
        private PersonResolver $persons,
    ) {
    }

    public function get(): ?Person
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->persons->fromUser($user) : null;
    }
}
