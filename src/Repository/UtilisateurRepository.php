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
            ->join('u.parametres', 'p')
            ->where('u.id != :userId')
            ->andWhere('u.statutCompte = :actif')
            ->andWhere('p.visibiliteProfil != :personne')
            ->setParameter('userId', $user->getId())
            ->setParameter('actif', Utilisateur::STATUT_ACTIF)
            ->setParameter('personne', 'PERSONNE');

        /*
         * =========================
         *  RÈGLES DE VISIBILITÉ AVANCÉE
         * =========================
         */

        $qb->andWhere(
            $qb->expr()->orX(
                'p.visibiliteProfil = :toutLeMonde',
                $qb->expr()->andX(
                    'p.visibiliteProfil = :avancee',

                    '(p.visibiliteAgeMin IS NULL OR :viewerAge >= p.visibiliteAgeMin)',
                    '(p.visibiliteAgeMax IS NULL OR :viewerAge <= p.visibiliteAgeMax)',
                    '(p.visibiliteGenre IS NULL OR p.visibiliteGenre = :viewerGenre)',
                    '(p.visibiliteVille IS NULL OR p.visibiliteVille = :viewerVille)'
                )
            )
        )
            ->setParameter('toutLeMonde', 'TOUT_LE_MONDE')
            ->setParameter('avancee', 'AVANCEE')
            ->setParameter('viewerAge', $user->getAge())
            ->setParameter('viewerGenre', $user->getGenre())
            ->setParameter('viewerVille', $user->getVille());

        /*
         * =========================
         *  FILTRES DE DÉCOUVERTE
         * =========================
         */

        if ($parametres) {

            if ($parametres->getFiltreAgeMin() !== null) {
                $qb->andWhere('u.age >= :ageMin')
                    ->setParameter('ageMin', $parametres->getFiltreAgeMin());
            }

            if ($parametres->getFiltreAgeMax() !== null) {
                $qb->andWhere('u.age <= :ageMax')
                    ->setParameter('ageMax', $parametres->getFiltreAgeMax());
            }

            if ($parametres->getFiltreGenre() !== null) {
                $qb->andWhere('u.genre = :genre')
                    ->setParameter('genre', $parametres->getFiltreGenre());
            }
        }

        return $qb->setMaxResults(20)
            ->getQuery()
            ->getResult();
    }



// verifier que l utilisateur permet la visibilité de son profils
// rajouter des boutons pour defiler
//un profil a la foi
//que les utilisateur pas de admin
}
