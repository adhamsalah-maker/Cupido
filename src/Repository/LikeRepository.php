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
            ->where('(l.emetteur = :user OR l.cible = :user)')
            ->andWhere('l.estMatch = true')
            ->andWhere('l.type = :type')
            ->setParameter('user', $user)
            ->setParameter('type', 'LIKE')
            ->orderBy('l.dateLike', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
