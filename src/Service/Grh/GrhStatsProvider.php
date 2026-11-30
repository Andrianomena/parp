<?php

namespace App\Service\Grh;

use App\Entity\Employee;
use App\Repository\DepartmentRepository;
use App\Repository\EmployeeRepository;

final class GrhStatsProvider
{
    public function __construct(
        private readonly EmployeeRepository $employees,
        private readonly DepartmentRepository $departments,
    ) {
    }

    /**
     * @return array{
     *     totalEmployees: int,
     *     totalDepartments: int,
     *     incompleteEmployees: int,
     *     newEmployeesThisMonth: int,
     *     recentEmployees: list<Employee>,
     *     employeesByDepartment: list<array{departmentId: int, departmentName: string, employeeCount: int|string}>
     * }
     */
    public function dashboard(): array
    {
        $monthStart = (new \DateTimeImmutable())->modify('first day of this month')->setTime(0, 0);

        return [
            'totalEmployees' => $this->employees->count([]),
            'totalDepartments' => $this->departments->count([]),
            'incompleteEmployees' => $this->countIncomplete(),
            'newEmployeesThisMonth' => (int) $this->employees->createQueryBuilder('e')
                ->select('COUNT(e.id)')
                ->andWhere('e.createdAt >= :start')
                ->andWhere('e.createdAt < :end')
                ->setParameter('start', $monthStart)
                ->setParameter('end', $monthStart->modify('+1 month'))
                ->getQuery()
                ->getSingleScalarResult(),
            'recentEmployees' => $this->employees->createQueryBuilder('e')
                ->leftJoin('e.person', 'p')->addSelect('p')
                ->leftJoin('e.department', 'd')->addSelect('d')
                ->orderBy('e.createdAt', 'DESC')
                ->addOrderBy('e.id', 'DESC')
                ->setMaxResults(20)
                ->getQuery()
                ->getResult(),
            'employeesByDepartment' => $this->employees->createQueryBuilder('e')
                ->select('d.id AS departmentId', 'd.name AS departmentName', 'COUNT(e.id) AS employeeCount')
                ->innerJoin('e.department', 'd')
                ->groupBy('d.id', 'd.name')
                ->orderBy('employeeCount', 'DESC')
                ->getQuery()
                ->getArrayResult(),
        ];
    }

    // Dossier incomplet : pièce d'identité, poste ou département manquant.
    private function countIncomplete(): int
    {
        return (int) $this->employees->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->leftJoin('e.person', 'p')
            ->andWhere('p.identityDocumentNumber IS NULL OR e.position IS NULL OR e.department IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
