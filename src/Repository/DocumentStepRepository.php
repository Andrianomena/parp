<?php
// src/Repository/DocumentStepRepository.php
namespace App\Repository;

use App\Entity\DocumentStep;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DocumentStep>
 */
class DocumentStepRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DocumentStep::class);
    }
}