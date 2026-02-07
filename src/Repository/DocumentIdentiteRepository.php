<?php

namespace App\Repository;

use App\Entity\DocumentIdentite;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DocumentIdentite>
 */
class DocumentIdentiteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DocumentIdentite::class);
    }

    /**
     * Count documents pending verification
     */
    public function countPendingVerifications(): int {
        return $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->andWhere('d.statutVerification = :statut')
            ->setParameter('statut', DocumentIdentite::STATUT_EN_ATTENTE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Get all pending verifications with user details
     * @return DocumentIdentite[]
     */
    public function findPendingVerifications(): array {
        return $this->createQueryBuilder('d')
            ->join('d.utilisateur', 'u')
            ->andWhere('d.statutVerification = :statut')
            ->setParameter('statut', DocumentIdentite::STATUT_EN_ATTENTE)
            ->orderBy('d.dateDepot', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
