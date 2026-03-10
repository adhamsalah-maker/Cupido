<?php

namespace App\Repository;

use App\Entity\Like;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Like>
 */
class LikeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Like::class);
    }
    public function findExistingLike(Utilisateur $emetteur, Utilisateur $cible): ?Like
    {
        return $this->findOneBy([
            'emetteur' => $emetteur,
            'cible' => $cible
        ]);
    }

    public function findReciprocalLike(Utilisateur $moi, Utilisateur $lautre): ?Like
    {
        return $this->findOneBy([
            'emetteur' => $lautre,
            'cible' => $moi
        ]);
    }
    public function findMatchesForUser(Utilisateur $user): array
    {
        return $this->createQueryBuilder('l')
            ->where('l.emetteur = :user')
            ->andWhere('l.estMatch = true')
            ->andWhere('l.type = :type')
            ->setParameter('user', $user)
            ->setParameter('type', 'LIKE')
            ->orderBy('l.dateLike', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns true if $a and $b have a match
     */
    public function hasMutualMatchWith(Utilisateur $a, Utilisateur $b): bool
    {
        $count = (int) $this->createQueryBuilder('l')
            ->select('COUNT(l.id)')
            ->where('(l.emetteur = :a AND l.cible = :b) OR (l.emetteur = :b AND l.cible = :a)')
            ->andWhere('l.estMatch = true')
            ->andWhere('l.type = :type')
            ->setParameter('a', $a)
            ->setParameter('b', $b)
            ->setParameter('type', 'LIKE')
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }
}
