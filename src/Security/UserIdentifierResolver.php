<?php

namespace App\Security;

use App\Entity\Employee;
use App\Entity\User;
use App\Repository\EmployeeRepository;
use App\Repository\UserRepository;
use App\Service\Person\PersonIdentifierNormalizer;

/**
 * Retrouve le compte d'un identifiant de connexion : adresse e-mail ou
 * numéro de pièce d'identité de l'employé.
 *
 * Partagé par la connexion web et celle de l'application mobile. Le numéro
 * est normalisé comme à l'enregistrement (majuscules, sans espaces ni
 * tirets) : « 101 011-012 345 » trouve « 101011012345 ».
 */
final class UserIdentifierResolver
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly EmployeeRepository $employees,
        private readonly PersonIdentifierNormalizer $normalizer,
    ) {
    }

    public function find(string $identifier): ?User
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        // 1. Adresse e-mail (enregistrée en minuscules par l'administration).
        if (str_contains($identifier, '@')) {
            return $this->users->findOneBy(['email' => mb_strtolower($identifier)])
                ?? $this->users->findOneBy(['email' => $identifier]);
        }

        // 2. Numéro de pièce d'identité de l'employé.
        $number = $this->normalizer->normalizeIdentityDocumentNumber($identifier);
        $employee = $number !== null ? $this->employees->findOneByIdentityDocumentNumber($number) : null;

        return $employee instanceof Employee ? $employee : null;
    }
}
