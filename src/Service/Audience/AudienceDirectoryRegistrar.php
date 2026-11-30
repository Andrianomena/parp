<?php

namespace App\Service\Audience;

use App\Entity\AudienceRequest;
use App\Entity\Organization;
use App\Entity\Person;
use App\Enum\OrganizationTypeEnum;
use App\Repository\OrganizationRepository;
use App\Service\Person\ContactAlreadyUsedException;
use App\Service\Person\IdentityData;
use App\Service\Person\IdentityMismatchException;
use App\Service\Person\PersonResolver;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre la personne et l'organisation déclarées sur une demande publique.
 *
 * Le dépôt public ne consulte pas l'annuaire. Le rattachement n'a lieu qu'au
 * moment où la demande est acceptée ou reportée. Une fiche déjà présente est
 * réutilisée sans être modifiée.
 */
final class AudienceDirectoryRegistrar
{
    public function __construct(
        private readonly PersonResolver $persons,
        private readonly OrganizationRepository $organizations,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function register(AudienceRequest $request): void
    {
        if ($request->getRequester() instanceof Person) {
            return;
        }

        $lastName = trim((string) $request->getRequesterLastName());
        $number = trim((string) $request->getRequesterIdentityDocumentNumber());
        if ($lastName === '' || $number === '') {
            throw new \DomainException('La demande ne contient pas l’identité du demandeur. La décision n’a pas été enregistrée.');
        }

        $person = $this->person($request, $lastName, $number);
        if ($person->getIdentityDocumentType() !== null
            && $request->getRequesterIdentityDocumentType() !== null
            && $person->getIdentityDocumentType() !== $request->getRequesterIdentityDocumentType()) {
            throw new \DomainException('Le type de pièce ne correspond pas à la fiche existante. La décision n’a pas été enregistrée.');
        }

        $request->setRequester($person);
        if ($request->getRequesterKind() === 'organization') {
            $request->setRepresentative($person);
            $request->setOrganization($this->organization($request));
        }
    }

    private function person(AudienceRequest $request, string $lastName, string $number): Person
    {
        $data = new IdentityData(
            lastName: $lastName,
            identityDocumentNumber: $number,
            firstName: $request->getRequesterFirstName(),
            gender: $request->getRequesterGender(),
            birthDate: $request->getRequesterBirthDate(),
            birthPlace: $request->getRequesterBirthPlace(),
            identityDocumentType: $request->getRequesterIdentityDocumentType(),
            identityDocumentDate: $request->getRequesterIdentityDocumentDate(),
            identityDocumentPlace: $request->getRequesterIdentityDocumentPlace(),
            email: $request->getRequesterEmail(),
            phone: $request->getRequesterPhone(),
        );

        try {
            return $this->persons->resolve($data, completeExisting: false)->person;
        } catch (IdentityMismatchException) {
            throw new \DomainException('Le numéro de pièce correspond déjà à une autre personne. La décision n’a pas été enregistrée.');
        } catch (ContactAlreadyUsedException) {
            return $this->persons->resolve(new IdentityData(
                lastName: $lastName,
                identityDocumentNumber: $number,
                firstName: $request->getRequesterFirstName(),
                gender: $request->getRequesterGender(),
                birthDate: $request->getRequesterBirthDate(),
                birthPlace: $request->getRequesterBirthPlace(),
                identityDocumentType: $request->getRequesterIdentityDocumentType(),
                identityDocumentDate: $request->getRequesterIdentityDocumentDate(),
                identityDocumentPlace: $request->getRequesterIdentityDocumentPlace(),
                phone: $request->getRequesterPhone(),
            ), completeExisting: false)->person;
        } catch (\InvalidArgumentException $exception) {
            throw new \DomainException($exception->getMessage());
        }
    }

    private function organization(AudienceRequest $request): Organization
    {
        $linked = $request->getOrganization();
        if ($linked instanceof Organization) {
            return $linked;
        }

        $name = trim((string) $request->getRequesterOrganizationName());
        if ($name === '') {
            throw new \DomainException('Le nom de l’organisation est manquant. La décision n’a pas été enregistrée.');
        }

        $existing = $this->organizations->findOneByName($name);
        if ($existing instanceof Organization) {
            return $existing;
        }

        $organization = (new Organization())->setName($name)->setType(OrganizationTypeEnum::OTHER);
        $this->em->persist($organization);

        return $organization;
    }
}
