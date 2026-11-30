<?php

namespace App\Repository;

use App\Entity\Employee;
use App\Entity\User;
use App\Enum\UserStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Liste d'administration des comptes (employés), avec recherche et filtres.
     *
     * @param string|null $account 'with' (peut se connecter), 'without' ou null
     */
    public function adminSearch(?string $search, ?string $account, ?UserStatusEnum $status): QueryBuilder
    {
        $query = $this->getEntityManager()->createQueryBuilder()
            ->select('e', 'p')->from(Employee::class, 'e')
            ->leftJoin('e.person', 'p')
            ->orderBy('p.lastName', 'ASC')->addOrderBy('p.firstName', 'ASC')->addOrderBy('e.id', 'ASC');

        $search = trim((string) $search);
        if ($search !== '') {
            $query->andWhere('LOWER(p.lastName) LIKE :q OR LOWER(p.firstName) LIKE :q OR LOWER(e.email) LIKE :q OR LOWER(e.code) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower($search), '%_').'%');
        }
        $hasAccount = "e.email IS NOT NULL AND e.email != '' AND e.password IS NOT NULL AND e.password != ''";
        if ($account === 'with') {
            $query->andWhere($hasAccount);
        } elseif ($account === 'without') {
            $query->andWhere('NOT ('.$hasAccount.')');
        }
        if ($status !== null) {
            $query->andWhere('e.status = :status')->setParameter('status', $status);
        }

        return $query;
    }
}
