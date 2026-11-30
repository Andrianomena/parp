<?php

namespace App\Service\Grh;

use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Person;
use App\Enum\MaritalStatusEnum;
use App\Service\Sequence\SequenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Uid\Uuid;

final class EmployeeManager
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly SequenceGenerator $sequences,
    ) {
    }

    /**
     * Code (scanné sur le badge) : UUID aléatoire, impossible à deviner.
     * Numéro de série du badge : séquence « employee_serial_number ».
     */
    public function create(Employee $employee, ?string $plainPassword = null): void
    {
        $this->applyPassword($employee, $plainPassword);

        $this->em->wrapInTransaction(function () use ($employee): void {
            if (null === $employee->getCode()) {
                $employee->setCode(Uuid::v4()->toRfc4122());
            }
            if (null === $employee->getSerialNumber()) {
                $employee->setSerialNumber($this->sequences->nextEmployeeSerialNumber());
            }

            $this->em->persist($employee);
        });
    }

    public function update(Employee $employee, ?string $plainPassword = null): void
    {
        $this->applyPassword($employee, $plainPassword);
        $this->em->flush();
    }

    public function updateFamily(Employee $employee, ?Employee $spouseEmployee, ?Person $spousePerson): void
    {
        $previous = $employee->getSpouse();

        if (MaritalStatusEnum::MARRIED !== $employee->getMaritalStatus()) {
            $employee->setSpouseEmployee(false);
            $employee->setSpouse(null);
        } elseif ($employee->isSpouseEmployee()) {
            $person = $spouseEmployee?->getPerson();
            if (null === $person) {
                throw new \DomainException('Sélectionnez l’employé(e) conjoint(e).');
            }
            if ($spouseEmployee === $employee) {
                throw new \DomainException('Un employé ne peut pas être son propre conjoint.');
            }

            $other = $this->em->getRepository(Employee::class)->findOneBy(['spouse' => $person]);
            if (null !== $other && $other !== $employee) {
                throw new \DomainException('Cette personne est déjà enregistrée comme conjoint(e) d’un autre employé.');
            }

            $employee->setSpouse($person);
        } else {
            $employee->setSpouse($spousePerson);
        }

        $this->em->wrapInTransaction(function () use ($employee, $previous): void {
            $this->em->flush();

            if (null !== $previous && $previous !== $employee->getSpouse()) {
                $this->removePersonIfUnused($previous);
            }
        });
    }

    public function addChild(Employee $employee, Person $child): void
    {
        $this->em->persist($child);
        $employee->addChild($child);
        $this->em->flush();
    }

    public function removeChild(Employee $employee, Person $child): void
    {
        $this->em->wrapInTransaction(function () use ($employee, $child): void {
            $employee->removeChild($child);
            $this->em->flush();
            $this->removePersonIfUnused($child);
        });
    }

    // Une personne reliée à un autre employé (dossier, conjoint, enfant) n'est jamais supprimée.
    private function removePersonIfUnused(Person $person): void
    {
        $count = fn (string $field): int => (int) $this->em->createQuery(
            sprintf('SELECT COUNT(e.id) FROM %s e WHERE e.%s = :person', Employee::class, $field)
        )->setParameter('person', $person)->getSingleScalarResult();

        $asChild = (int) $this->em->createQuery(
            sprintf('SELECT COUNT(e.id) FROM %s e JOIN e.children c WHERE c = :person', Employee::class)
        )->setParameter('person', $person)->getSingleScalarResult();

        if (0 === $count('person') + $count('spouse') + $asChild) {
            $this->em->remove($person);
            $this->em->flush();
        }
    }

    /**
     * Détache l'employé de ses relations avant de le supprimer.
     */
    public function delete(Employee $employee): void
    {
        $this->em->wrapInTransaction(function () use ($employee): void {
            // Le conjoint est le dossier d'un autre employé : ne pas le supprimer en cascade.
            if ($employee->isSpouseEmployee()) {
                $employee->setSpouse(null);
            }
            foreach ($employee->getSubordinates()->toArray() as $subordinate) {
                $employee->removeSubordinate($subordinate);
            }

            foreach (['manager', 'secretary'] as $field) {
                $this->em->createQueryBuilder()
                    ->update(Department::class, 'd')
                    ->set('d.'.$field, 'NULL')
                    ->where('d.'.$field.' = :employee')
                    ->setParameter('employee', $employee)
                    ->getQuery()
                    ->execute();
            }

            $this->em->remove($employee);
        });
    }

    private function applyPassword(Employee $employee, ?string $plainPassword): void
    {
        if (null === $plainPassword || '' === $plainPassword) {
            return;
        }

        $employee->setPassword($this->passwordHasher->hashPassword($employee, $plainPassword));
    }
}
