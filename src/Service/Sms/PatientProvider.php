<?php

namespace App\Service\Sms;

use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Person;
use App\Enum\PatientCategory;
use App\Repository\EmployeeRepository;
use App\Repository\PersonRepository;
use Doctrine\ORM\QueryBuilder;


final class PatientProvider
{
    public const PATIENT_CONDITION = 'EXISTS (SELECT 1 FROM App\Entity\Employee pe1 WHERE pe1.person = p)'
        . ' OR EXISTS (SELECT 1 FROM App\Entity\Employee pe2 WHERE pe2.spouse = p)'
        . ' OR EXISTS (SELECT 1 FROM App\Entity\Employee pe3 JOIN pe3.children pc WHERE pc = p)';

    public function __construct(
        private readonly PersonRepository $persons,
        private readonly EmployeeRepository $employees,
    ) {
    }

    public function searchQueryBuilder(string $search = ''): QueryBuilder
    {
        $qb = $this->persons->createQueryBuilder('p')
            ->andWhere('(' . self::PATIENT_CONDITION . ')');

        if ($search !== '') {
            $qb->andWhere('(LOWER(p.lastName) LIKE :s OR LOWER(p.firstName) LIKE :s OR LOWER(p.identityDocumentNumber) LIKE :s)')
                ->setParameter('s', '%' . mb_strtolower($search) . '%');
        }

        return $qb->orderBy('p.lastName', 'ASC')->addOrderBy('p.firstName', 'ASC');
    }

    public function profileOf(Person $person): ?PatientProfile
    {
        $employee = $this->employees->findOneBy(['person' => $person]);
        if ($employee !== null) {
            return new PatientProfile(PatientCategory::EMPLOYEE, [$employee]);
        }

        $spouseOf = $this->employees->findBy(['spouse' => $person]);
        if ($spouseOf !== []) {
            return new PatientProfile(PatientCategory::SPOUSE, array_values($spouseOf));
        }

        $parents = $person->getEmployees()->toArray();
        if ($parents !== []) {
            return new PatientProfile(PatientCategory::CHILD, array_values($parents));
        }

        return null;
    }

    /**
     * @return list<array{person: Person, category: PatientCategory}>
     */
    public function familyOf(Person $person): array
    {
        $employees = $this->relatedEmployees($person);

        return $employees === [] ? [] : self::buildFamily($employees);
    }

    /**
     * @return list<Employee>
     */
    private function relatedEmployees(Person $person): array
    {
        $found = [];
        $lists = [
            $this->employees->findBy(['person' => $person]),
            $this->employees->findBy(['spouse' => $person]),
            $person->getEmployees()->toArray(),
        ];
        foreach ($lists as $list) {
            foreach ($list as $employee) {
                $found[spl_object_id($employee)] = $employee;
            }
        }

        return array_values($found);
    }

    /**
     * @param list<Employee> $employees
     *
     * @return list<array{person: Person, category: PatientCategory}>
     */
    public static function buildFamily(array $employees): array
    {
        $members = [];
        $add = static function (?Person $person, PatientCategory $category) use (&$members): void {
            if ($person !== null && !isset($members[spl_object_id($person)])) {
                $members[spl_object_id($person)] = ['person' => $person, 'category' => $category];
            }
        };

        foreach ($employees as $employee) {
            $add($employee->getPerson(), PatientCategory::EMPLOYEE);
            $add($employee->getSpouse(), PatientCategory::SPOUSE);
            foreach ($employee->getChildren() as $child) {
                $add($child, PatientCategory::CHILD);
            }
        }

        return array_values($members);
    }

    public function departmentFor(Person $person): ?Department
    {
        return $this->profileOf($person)?->employee()?->getDepartment();
    }
}
