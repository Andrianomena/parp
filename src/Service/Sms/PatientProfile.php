<?php

namespace App\Service\Sms;

use App\Entity\Employee;
use App\Enum\PatientCategory;

final readonly class PatientProfile
{
    /**
     * @param list<Employee> $employees Employé(s) auquel le patient se rattache (lui-même, son conjoint ou ses parents)
     */
    public function __construct(
        public PatientCategory $category,
        public array $employees,
    ) {
    }

    public function employee(): ?Employee
    {
        return $this->employees[0] ?? null;
    }
}
