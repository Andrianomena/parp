<?php
// src/Repository/ValidationLogRepository.php
namespace App\Repository;

use App\Entity\ValidationLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ValidationLog>
 */
class ValidationLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ValidationLog::class);
    }
}