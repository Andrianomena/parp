<?php

namespace App\Service\Audience;

use App\Entity\AudienceRequest;
use App\Entity\Organization;
use App\Entity\Person;
use App\Service\Person\ContactAlreadyUsedException;
use App\Service\Person\IdentityData;
use App\Service\Person\IdentityMismatchException;
use App\Service\Person\IdentityWarning;
use App\Service\Person\PersonResolver;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Complétion par l'accueil des fiches créées à l'acceptation d'une demande.
 *
 * À l'acceptation ou au report, {@see AudienceDirectoryRegistrar} inscrit le
 * demandeur (Person) et, pour une personne morale, l'organisation
 * (Organization). L'accueil vérifie ensuite ces fiches pour qu'elles soient
 * réutilisables :
 * - Person : seuls les champs encore vides sont complétés, avec les données
 *   déclarées ou lues sur la pièce présentée ; un champ déjà renseigné n'est
 *   jamais écrasé ({@see PersonResolver} avec completeExisting) ;
 * - Organization : le type et les coordonnées sont saisis ou corrigés.
 */
final class AudienceDirectoryCompletion
{
    /** Champs de la fiche Person que l'accueil peut compléter, avec leur libellé. */
    public const PERSON_FIELDS = [
        'firstName' => 'Prénom(s)',
        'gender' => 'Sexe',
        'birthDate' => 'Date de naissance',
        'birthPlace' => 'Lieu de naissance',
        'identityDocumentDate' => 'Date de délivrance de la pièce',
        'identityDocumentPlace' => 'Lieu de délivrance de la pièce',
        'identityDocumentExpiryDate' => 'Date d’expiration de la pièce',
        'identityDocumentIssuingAuthority' => 'Autorité de délivrance',
        'email' => 'Adresse e-mail',
        'phone' => 'Téléphone',
        'address' => 'Adresse',
    ];

    public function __construct(
        private readonly PersonResolver $persons,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** La demande a-t-elle des fiches à vérifier (acceptée ou reportée, demandeur inscrit) ? */
    public function isAvailable(AudienceRequest $request): bool
    {
        return in_array($request->getStatus(), ['accepted', 'postponed'], true)
            && $request->getRequester() instanceof Person;
    }

    /**
     * Valeurs actuelles de la fiche, pour chaque champ complétable.
     *
     * @return array<string, mixed>
     */
    public function personValues(Person $person): array
    {
        $values = [];
        foreach (array_keys(self::PERSON_FIELDS) as $field) {
            $values[$field] = $person->{'get'.ucfirst($field)}();
        }

        return $values;
    }

    /**
     * Champs encore vides sur la fiche, préremplis avec la valeur déclarée dans
     * la demande lorsqu'elle existe (l'agent peut la corriger avant d'enregistrer).
     *
     * @return array<string, mixed>
     */
    public function missingPersonFields(Person $person, AudienceRequest $request): array
    {
        $declared = $this->declaredValues($request);
        $missing = [];
        foreach ($this->personValues($person) as $field => $value) {
            if ($value === null || (is_string($value) && trim($value) === '')) {
                $missing[$field] = $declared[$field] ?? null;
            }
        }

        return $missing;
    }

    /**
     * Valeurs déclarées par le demandeur, pour comparaison avec la fiche.
     *
     * @return array<string, mixed>
     */
    public function declaredValues(AudienceRequest $request): array
    {
        return [
            'firstName' => $request->getRequesterFirstName(),
            'gender' => $request->getRequesterGender(),
            'birthDate' => $request->getRequesterBirthDate(),
            'birthPlace' => $request->getRequesterBirthPlace(),
            'identityDocumentDate' => $request->getRequesterIdentityDocumentDate(),
            'identityDocumentPlace' => $request->getRequesterIdentityDocumentPlace(),
            'email' => $request->getRequesterEmail(),
            'phone' => $request->getRequesterPhone(),
        ];
    }

    /**
     * Complète les champs vides de la fiche du demandeur. Les champs déjà
     * renseignés sont conservés, même si une autre valeur est transmise.
     *
     * @param array<string, mixed> $values
     *
     * @return list<IdentityWarning> avertissements non bloquants (téléphone déjà utilisé…)
     *
     * @throws \DomainException si l'e-mail appartient déjà à une autre personne
     */
    public function completePerson(AudienceRequest $request, array $values): array
    {
        $person = $request->getRequester();
        if (!$person instanceof Person || !$this->isAvailable($request)) {
            throw new \DomainException('Cette demande n’a pas de fiche à compléter.');
        }

        try {
            return $this->persons->resolve(new IdentityData(
                // Identifiants de la fiche elle-même : la résolution retrouve
                // cette personne et n'en complète que les champs vides.
                lastName: (string) $person->getLastName(),
                identityDocumentNumber: (string) $person->getIdentityDocumentNumber(),
                firstName: $values['firstName'] ?? null,
                gender: $values['gender'] ?? null,
                birthDate: $values['birthDate'] ?? null,
                birthPlace: $values['birthPlace'] ?? null,
                identityDocumentType: $person->getIdentityDocumentType(),
                identityDocumentDate: $values['identityDocumentDate'] ?? null,
                identityDocumentPlace: $values['identityDocumentPlace'] ?? null,
                identityDocumentExpiryDate: $values['identityDocumentExpiryDate'] ?? null,
                identityDocumentIssuingAuthority: $values['identityDocumentIssuingAuthority'] ?? null,
                email: $values['email'] ?? null,
                phone: $values['phone'] ?? null,
                address: $values['address'] ?? null,
            ), completeExisting: true)->warnings;
        } catch (ContactAlreadyUsedException) {
            throw new \DomainException('Cette adresse e-mail est déjà utilisée par une autre personne. Laissez le champ vide ou indiquez une autre adresse.');
        } catch (IdentityMismatchException|\InvalidArgumentException) {
            throw new \DomainException('La fiche du demandeur ne peut pas être complétée : son numéro de pièce est manquant ou ne correspond plus. Contactez un administrateur.');
        }
    }

    /** Enregistre le type et les coordonnées de l'organisation saisis par l'accueil. */
    public function saveOrganization(Organization $organization): void
    {
        $organization->setUpdatedAt(new \DateTimeImmutable());
        $this->em->flush();
    }
}
