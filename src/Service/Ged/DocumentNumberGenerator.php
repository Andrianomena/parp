<?php

namespace App\Service\Ged;

use App\Entity\Document;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Génère les numéros de documents : GED-2026-00001, GED-2026-00002, ...
 */
final class DocumentNumberGenerator
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function next(): string
    {
        $prefix = 'GED-'.date('Y').'-';

        $last = $this->em->createQueryBuilder()
            ->select('d.number')
            ->from(Document::class, 'd')
            ->where('d.number LIKE :prefix')
            ->setParameter('prefix', $prefix.'%')
            ->orderBy('d.number', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        $next = $last ? ((int) substr($last['number'], \strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 5, '0', \STR_PAD_LEFT);
    }
}
