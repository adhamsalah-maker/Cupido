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
        $parametres = $user->getParametres();

        $qb = $this->createQueryBuilder('u')
            ->where('u.id != :userId') // Ne pas s'afficher soi-même
            ->andWhere('u.statutVisibilite = true') // Profil visible
            ->andWhere('u.statutCompte = :actif') // Compte actif
            ->setParameter('userId', $user->getId())
            ->setParameter('actif', Utilisateur::STATUT_ACTIF);

        if ($parametres) {

            // Filtre âge minimum
            if ($parametres->getFiltreAgeMin() !== null) {
                $qb->andWhere('u.age >= :ageMin')
                    ->setParameter('ageMin', $parametres->getFiltreAgeMin());
            }

            // Filtre âge maximum
            if ($parametres->getFiltreAgeMax() !== null) {
                $qb->andWhere('u.age <= :ageMax')
                    ->setParameter('ageMax', $parametres->getFiltreAgeMax());
            }

            // Filtre genre
            if ($parametres->getFiltreGenre() !== null) {
                $qb->andWhere('u.genre = :genre')
                    ->setParameter('genre', $parametres->getFiltreGenre());
            }
        }

        $qb->setMaxResults(20);

        return $qb->getQuery()->getResult();
    }

// verifier que l utilisateur permet la visibilité de son profils
// rajouter des boutons pour defiler
//un profil a la foi
//que les utilisateur pas de admin
}
