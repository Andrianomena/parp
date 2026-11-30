<?php

namespace App\Service\Person;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\User;
use App\Repository\PersonRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Résout l'identité d'une personne physique (plaignant ou acteur interne).
 *
 * `Person` est une entité partagée par plusieurs modules (RH, audiences,
 * badges, contrôle d'accès) : ce service ne modifie ni son mapping ni ses
 * contraintes. Il compose avec le modèle existant, notamment :
 * - `createdAt` n'est pas initialisé automatiquement par l'entité ;
 * - `email` et `phone` restent soumis à leur index UNIQUE.
 *
 * La déduplication se fait exclusivement sur le numéro de pièce d'identité
 * canonicalisé : si une personne existe déjà, elle est réutilisée et seuls ses
 * champs vides sont complétés ; sinon, une nouvelle personne est créée.
 *
 * Un email déjà rattaché à une autre personne est bloquant : l'appelant reçoit
 * une {@see ContactAlreadyUsedException} et doit demander une correction. Un
 * téléphone déjà utilisé produit seulement un {@see IdentityWarning} : la
 * personne est créée sans ce numéro, sans bloquer le dépôt.
 */
final class PersonResolver
{
    private const LOCK_PREFIX = 'person-identity-';

    public function __construct(
        private readonly PersonRepository $persons,
        private readonly EntityManagerInterface $entityManager,
        private readonly PersonIdentifierNormalizer $normalizer,
        private readonly LockFactory $lockFactory,
    ) {}

    /**
     * Retourne la personne correspondant aux données fournies.
     *
     * Les verrous garantissent qu'une même pièce d'identité ou qu'un même
     * contact ne peut pas être créé deux fois par deux requêtes simultanées.
     * La méthode flush l'EntityManager : elle doit être appelée avant de
     * construire d'autres entités.
     * Avec $completeExisting à false, les fiches existantes ne sont pas modifiées.
     *
     * @throws \InvalidArgumentException si le nom ou le numéro de pièce est vide
     * @throws IdentityMismatchException si le nom ne correspond pas au numéro de pièce
     * @throws ContactAlreadyUsedException si l'email est déjà utilisé par une autre personne
     */
    public function resolve(IdentityData $data, bool $completeExisting = true): IdentityResolution
    {
        $lastName = trim($data->lastName);

        if ($lastName === '') {
            throw new \InvalidArgumentException('Le nom de la personne est requis.');
        }

        $number = $this->normalizer->normalizeIdentityDocumentNumber($data->identityDocumentNumber);

        if ($number === null) {
            throw new \InvalidArgumentException('Le numéro de pièce d’identité est requis pour identifier une personne.');
        }

        $email = $this->normalizer->normalizeEmail($data->email);
        $phone = $this->normalizer->normalizePhone($data->phone);

        $lockKeys = [self::LOCK_PREFIX . hash('xxh128', $number)];

        if ($email !== null) {
            $lockKeys[] = self::LOCK_PREFIX . 'email-' . hash('xxh128', $email);
        }

        if ($phone !== null) {
            $lockKeys[] = self::LOCK_PREFIX . 'phone-' . hash('xxh128', $phone);
        }

        // Ordre stable : deux requêtes qui partagent des clés les acquièrent
        // toujours dans le même ordre, sans interblocage.
        $lockKeys = array_values(array_unique($lockKeys));
        sort($lockKeys);

        $locks = [];

        foreach ($lockKeys as $lockKey) {
            $lock = $this->lockFactory->createLock($lockKey);
            $lock->acquire(true);
            $locks[] = $lock;
        }

        try {
            $person = $this->persons->findOneBy(['identityDocumentNumber' => $number]);

            // Le numéro seul ne suffit pas : sans contrôle du nom, un tiers
            // pourrait rattacher sa doléance à une personne existante.
            if ($person !== null && !$this->normalizer->sameName($person->getLastName(), $lastName)) {
                throw new IdentityMismatchException();
            }

            $isNew = $person === null;
            if ($isNew) {
                $person = $this->createPerson($data, $lastName, $number);
            }

            $warnings = $isNew || $completeExisting ? $this->completeMissingFields($person, $data, $lastName) : [];

            // Persisté seulement une fois les contacts validés : un email déjà
            // pris ne doit pas laisser une personne à moitié construite dans
            // l'EntityManager.
            if (!$this->entityManager->contains($person)) {
                $this->entityManager->persist($person);
            }

            $this->entityManager->flush();

            return new IdentityResolution($person, $warnings);
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $lock->release();
            }
        }
    }

    /**
     * Retourne la personne associée au compte interne, ou `null` si le compte
     * n'est pas un employé ou n'a pas encore d'identité.
     */
    public function fromUser(User $user): ?Person
    {
        return $user instanceof Employee ? $user->getPerson() : null;
    }

    private function createPerson(IdentityData $data, string $lastName, string $number): Person
    {
        $person = new Person();
        // Le modèle d'origine de `Person` n'initialise pas `createdAt`.
        $person->setCreatedAt(new \DateTimeImmutable());
        $person->setLastName($lastName);
        $person->setIdentityDocumentNumber($number);

        if ($data->identityDocumentType !== null) {
            $person->setIdentityDocumentType($data->identityDocumentType);
        }

        return $person;
    }

    /**
     * Complète les champs encore vides de la personne.
     *
     * @return list<IdentityWarning> avertissements non bloquants
     */
    private function completeMissingFields(Person $person, IdentityData $data, string $lastName): array
    {
        $warnings = [];

        if (self::isBlank($person->getLastName()) && $lastName !== '') {
            $person->setLastName($lastName);
        }

        if (self::isBlank($person->getFirstName()) && !self::isBlank($data->firstName)) {
            $person->setFirstName(trim((string) $data->firstName));
        }

        if ($person->getGender() === null && $data->gender !== null) {
            $person->setGender($data->gender);
        }

        if ($person->getBirthDate() === null && $data->birthDate !== null) {
            $person->setBirthDate($data->birthDate);
        }

        if (self::isBlank($person->getBirthPlace()) && !self::isBlank($data->birthPlace)) {
            $person->setBirthPlace(trim((string) $data->birthPlace));
        }

        if ($person->getIdentityDocumentDate() === null && $data->identityDocumentDate !== null) {
            $person->setIdentityDocumentDate($data->identityDocumentDate);
        }

        if (self::isBlank($person->getIdentityDocumentPlace()) && !self::isBlank($data->identityDocumentPlace)) {
            $person->setIdentityDocumentPlace(trim((string) $data->identityDocumentPlace));
        }

        if ($person->getIdentityDocumentExpiryDate() === null && $data->identityDocumentExpiryDate !== null) {
            $person->setIdentityDocumentExpiryDate($data->identityDocumentExpiryDate);
        }

        if (self::isBlank($person->getIdentityDocumentIssuingAuthority()) && !self::isBlank($data->identityDocumentIssuingAuthority)) {
            $person->setIdentityDocumentIssuingAuthority(trim((string) $data->identityDocumentIssuingAuthority));
        }

        $this->applyEmailIfAvailable($person, $data->email);
        $this->applyPhoneIfAvailable($person, $data->phone, $warnings);

        if (self::isBlank($person->getAddress()) && !self::isBlank($data->address)) {
            $person->setAddress(trim((string) $data->address));
        }

        return $warnings;
    }

    /**
     * `person.email` est UNIQUE dans le modèle partagé : un email déjà utilisé
     * par une autre personne bloque la résolution au lieu d'être perdu
     * silencieusement. Un email identique à celui déjà stocké est sans effet.
     */
    private function applyEmailIfAvailable(Person $person, ?string $email): void
    {
        $email = $this->normalizer->normalizeEmail($email);

        if (!self::isBlank($person->getEmail()) || $email === null) {
            return;
        }

        $existing = $this->persons->findOneBy(['email' => $email]);

        if ($existing !== null && $existing !== $person) {
            throw ContactAlreadyUsedException::email();
        }

        $person->setEmail($email);
    }

    /**
     * `person.phone` est UNIQUE dans le modèle partagé. Un téléphone déjà
     * utilisé (famille, secrétariat) n'est pas enregistré pour cette personne,
     * mais il ne bloque pas le dépôt : un avertissement est remonté.
     *
     * @param list<IdentityWarning> $warnings
     */
    private function applyPhoneIfAvailable(Person $person, ?string $phone, array &$warnings): void
    {
        $phone = $this->normalizer->normalizePhone($phone);

        if (!self::isBlank($person->getPhone()) || $phone === null) {
            return;
        }

        $existing = $this->persons->findOneBy(['phone' => $phone]);

        if ($existing !== null && $existing !== $person) {
            $warnings[] = IdentityWarning::PHONE_ALREADY_USED;

            return;
        }

        $person->setPhone($phone);
    }

    private static function isBlank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }
}
