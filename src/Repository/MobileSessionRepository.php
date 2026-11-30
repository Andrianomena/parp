<?php

namespace App\Repository;

use App\Entity\MobileSession;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MobileSession>
 */
class MobileSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MobileSession::class);
    }

    public function findOneByRefreshTokenHash(string $hash): ?MobileSession
    {
        return $this->findOneBy(['refreshTokenHash' => $hash]);
    }

    /** Révoque toutes les sessions mobiles encore ouvertes d'un utilisateur. */
    public function revokeAllFor(User $user, \DateTimeImmutable $now): int
    {
        return $this->createQueryBuilder('s')
            ->update()
            ->set('s.revokedAt', ':now')
            ->andWhere('s.user = :user')->andWhere('s.revokedAt IS NULL')
            ->setParameter('now', $now)->setParameter('user', $user)
            ->getQuery()->execute();
    }
}
