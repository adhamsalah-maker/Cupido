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
    // src/Repository/UtilisateurRepository.php

    // src/Repository/UtilisateurRepository.php

    public function findRecommandations(Utilisateur $user): array
    {
        $qb = $this->createQueryBuilder('u');

        // 1. Sous-requête pour trouver les ID des gens déjà likés/passés
        // CORRECTION ICI : On utilise getEntityManager() au lieu de _em
        $subQuery = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(l.cible)')
            ->from('App\Entity\Like', 'l')
            ->where('l.emetteur = :userId');

        // 2. Requête principale
        $qb->where('u.id != :userId')
            ->setParameter('userId', $user->getId());

        // --- EXCLUSION DES DÉJÀ VUS ---
        $qb->andWhere($qb->expr()->notIn('u.id', $subQuery->getDQL()));

        // 3. Visibilité
        $qb->andWhere('u.statutVisibilite = :visible')
            ->setParameter('visible', true);

        // 4. Exclure les Admins
        $qb->andWhere('u.roleMetier != :roleAdmin')
            ->setParameter('roleAdmin', Utilisateur::ROLE_MODERATEUR);

        // 5. Genre
        if ($user->getGenre() === 'HOMME') {
            $qb->andWhere('u.genre = :targetGenre')
                ->setParameter('targetGenre', 'FEMME');
        } elseif ($user->getGenre() === 'FEMME') {
            $qb->andWhere('u.genre = :targetGenre')
                ->setParameter('targetGenre', 'HOMME');
        }

        // 6. Age (+/- 5 ans)
        if ($user->getAge()) {
            $minAge = $user->getAge() - 5;
            $maxAge = $user->getAge() + 5;
            $qb->andWhere('u.age BETWEEN :minAge AND :maxAge')
                ->setParameter('minAge', $minAge)
                ->setParameter('maxAge', $maxAge);
        }

        $qb->setMaxResults(20);

        return $qb->getQuery()->getResult();
    }
}
