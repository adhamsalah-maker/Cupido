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
}
