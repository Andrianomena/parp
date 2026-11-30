<?php

namespace App\Repository;

use App\Entity\Role;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Role>
 */
class RoleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Role::class);
    }

    /**
     * Nombre d'utilisateurs par rôle (attribution directe).
     *
     * @return array<int, int> identifiant du rôle => nombre d'utilisateurs
     */
    public function countUsersByRole(): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('r.id AS id', 'COUNT(ur.id) AS users')
            ->leftJoin('r.userRoles', 'ur')
            ->groupBy('r.id')
            ->getQuery()->getArrayResult();

        return array_column(array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'users' => (int) $row['users']], $rows), 'users', 'id');
    }
}
