<?php

namespace App\Security\Mobile;

use App\Entity\Checkpoint;
use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\User;

/** Représentations JSON partagées par les réponses de l'API mobile. */
final class MobilePresenter
{
    /** @return array<string, mixed> */
    public static function agent(User $user): array
    {
        $person = $user instanceof Employee ? $user->getPerson() : null;

        return [
            'id' => $user->getId(),
            'email' => $user->getEmail(),
            'last_name' => $person?->getLastName(),
            'first_name' => $person?->getFirstName(),
        ];
    }

    /**
     * Identité de la personne scannée, pour que l'agent la compare à la
     * personne présente (photo en data URI, null s'il n'y en a pas).
     *
     * @return array<string, mixed>
     */
    public static function person(Person $person): array
    {
        $document = $person->getIdentityDocumentType();

        return [
            'last_name' => $person->getLastName(),
            'first_name' => $person->getFirstName(),
            'gender' => $person->getGender()?->value,
            'gender_label' => $person->getGender()?->label(),
            'birth_date' => $person->getBirthDate()?->format('Y-m-d'),
            'birth_place' => $person->getBirthPlace(),
            'identity_document' => [
                'type' => $document?->value,
                'type_label' => $document?->label(),
                'number' => $person->getIdentityDocumentNumber(),
                'issue_date' => $person->getIdentityDocumentDate()?->format('Y-m-d'),
                'issue_place' => $person->getIdentityDocumentPlace(),
                'expiry_date' => $person->getIdentityDocumentExpiryDate()?->format('Y-m-d'),
            ],
            'photo' => empty($person->getPhoto()) ? null : $person->getBase64(),
        ];
    }

    /**
     * Situation de l'employé scanné : poste, département, compte et badge.
     *
     * @return array<string, mixed>
     */
    public static function employee(Employee $employee): array
    {
        $department = $employee->getDepartment();
        $supervisor = $employee->getSupervisor()?->getPerson();

        return [
            'id' => $employee->getId(),
            'code' => $employee->getCode(),
            'serial_number' => $employee->getSerialNumber(),
            'position' => $employee->getPosition(),
            'department' => $department ? [
                'id' => $department->getId(),
                'name' => $department->getName(),
                'abbreviation' => $department->getAbbreviation(),
            ] : null,
            'supervisor' => $supervisor ? trim($supervisor->getLastName().' '.$supervisor->getFirstName()) : null,
            'status' => $employee->getStatus()?->value,
            'status_label' => $employee->getStatus()?->label(),
            'badge_status' => $employee->getBadgeStatus()?->value,
            'badge_status_label' => $employee->getBadgeStatus()?->label(),
        ];
    }

    /** @return array<string, mixed> */
    public static function zone(Checkpoint $zone): array
    {
        return [
            'id' => $zone->getId(),
            'name' => $zone->getName(),
            'location' => $zone->getLocation(),
            'color' => $zone->getColor()?->value,
            'color_label' => $zone->getColor()?->label(),
        ];
    }
}
