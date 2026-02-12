<?php

namespace App\Repository;

use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Utilisateur::class);
    }

    //    /**
    //     * @return Utilisateur[] Returns an array of Utilisateur objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('u')
    //            ->andWhere('u.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('u.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Utilisateur
    //    {
    //        return $this->createQueryBuilder('u')
    //            ->andWhere('u.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }


    //Partie modifiée le 12/02/2026 SK
    // src/Repository/UtilisateurRepository.php

    /**
     * Trouve des profils recommandés selon le profil de l'utilisateur connecté
     */
    public function findRecommandations(Utilisateur $user): array
    {
        $qb = $this->createQueryBuilder('u');

        $qb->where('u.id != :userId') // Règle 1 : Ne pas s'afficher soi-même
        ->setParameter('userId', $user->getId());

        // Règle 2 : Logique de Genre (À ADAPTER SELON TON CAHIER DES CHARGES)
        // Exemple simple : Si je suis un Homme, je vois des Femmes, et inversement.
        if ($user->getGenre() === 'HOMME') {
            $qb->andWhere('u.genre = :targetGenre')
                ->setParameter('targetGenre', 'FEMME');
        } elseif ($user->getGenre() === 'FEMME') {
            $qb->andWhere('u.genre = :targetGenre')
                ->setParameter('targetGenre', 'HOMME');
        }
        // Si "Autre" ou "Non binaire", on peut décider de tout afficher ou pas de filtre

        // Règle 3 : Tranche d'âge (Exemple : +/- 5 ans)
        if ($user->getAge()) {
            $minAge = $user->getAge() - 5;
            $maxAge = $user->getAge() + 5;

            $qb->andWhere('u.age BETWEEN :minAge AND :maxAge')
                ->setParameter('minAge', $minAge)
                ->setParameter('maxAge', $maxAge);
        }

        // Règle 4 : Limiter les résultats (pour ne pas charger 1000 profils)
        $qb->setMaxResults(20);

        return $qb->getQuery()->getResult();
    }
// verifier que l utilisateur permet la visibilité de son profils
// rajouter des boutons pour defiler
//un profil a la foi
//que les utilisateur pas de admin
}
