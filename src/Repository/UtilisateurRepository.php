<?php

namespace App\Repository;

use App\Entity\Utilisateur;
use App\Entity\ParametresUtilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository {
    public function __construct(ManagerRegistry $registry) {
        parent::__construct($registry, Utilisateur::class);
    }

    /**
     * Trouve des profils recommandés pour l'utilisateur connecté
     *
     * Cette méthode applique deux types de filtres :
     * 1. FILTRES DE VISIBILITÉ : Les profils cibles doivent accepter d'etre vus par moi
     * 2. FILTRES DE DÉCOUVERTE : J'applique mes préférences de recherche
     *
     * @param Utilisateur $user L'utilisateur connecté
     * @return Utilisateur[] Liste des profils recommandés (max 20)
     * @throws \DateMalformedStringException
     */
    public function findRecommandations(Utilisateur $user): array {
        $qb = $this->createQueryBuilder('u');

        $userLat = $user->getLatitude();
        $userLon = $user->getLongitude();

        // SELECT avec calcul de distance (badge sur le card de l'utilisateur: ex: 5km away)
        if ($userLat !== null && $userLon !== null) {
            $qb->select('u as profil', 'ST_Distance(u.location, ST_SetSRID(ST_MakePoint(:refLon, :refLat), 4326)) / 1000 as distance');
            $qb->setParameter('refLon', $userLon);
            $qb->setParameter('refLat', $userLat);
        } else {
            $qb->select('u as profil', '0 as distance');
        }

        $mesParametres = $user->getParametres();

        // ====================
        // EXCLUSIONS DE BASE
        // ====================

        // Exclure mon propre profil
        $qb->where('u.id != :userId')
            ->setParameter('userId', $user->getId());

        // Les profils déjà likés sont exclus.
        // Les profils passés restent visibles, mais reviennent en fin de liste.
        $qb->leftJoin(
            'App\Entity\Like',
            'interaction',
            'WITH',
            'interaction.cible = u AND interaction.emetteur = :currentUser'
        )
            ->setParameter('currentUser', $user)
            ->addSelect('CASE WHEN interaction.id IS NULL THEN 0 ELSE 1 END AS HIDDEN interactionPriority')
            ->addSelect('interaction.dateLike AS HIDDEN interactionDateLike')
            ->andWhere('(interaction.id IS NULL OR interaction.type = :passType)')
            ->setParameter('passType', 'PASS');

        // Exclure les modérateurs/admins
        $qb->andWhere('u.roleMetier != :roleAdmin')
            ->setParameter('roleAdmin', Utilisateur::ROLE_MODERATEUR);

        // ====================
        // FILTRES DE VISIBILITÉ
        // ====================

        $qb->leftJoin('u.parametres', 'p');

        // Critere 1 : Profil non visible
        // Si le profil cible a mis son compte en mode invisible, je ne le vois pas
        $qb->andWhere('p.visibiliteProfil != :invisible OR p.visibiliteProfil IS NULL')
            ->setParameter('invisible', ParametresUtilisateur::VISIBILITE_INVISIBLE);

        // Critere 2 : Visibilité par age (mon age)
        // Si le profil cible a défini une tranche d'age, mon age doit etre dedans
        $qb->andWhere('p.visibiliteAgeMin IS NULL OR :monAge >= p.visibiliteAgeMin')
            ->andWhere('p.visibiliteAgeMax IS NULL OR :monAge <= p.visibiliteAgeMax')
            ->setParameter('monAge', $user->getAge());

        // Critere 3 : Visibilité par genre (mon genre)
        // Si le profil cible a défini un genre, mon genre doit correspondre
        if ($user->getGenre()) {
            $qb->andWhere('p.visibiliteGenre IS NULL OR p.visibiliteGenre = :monGenre')
                ->setParameter('monGenre', $user->getGenre());
        }

        // Critere 4 : Visibilité par distance
        // Si le profil cible a défini une distance max, je dois être dans ce rayon
        $userLat = $user->getLatitude();
        $userLon = $user->getLongitude();

        if ($userLat !== null && $userLon !== null) {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL OR ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:userLon, :userLat), 4326), (p.visibiliteDistanceMax * 1000)) = true')
                ->setParameter('userLon', $userLon)
                ->setParameter('userLat', $userLat);
        } else {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL');
        }

        // ====================
        // FILTRES DE DECOUVERTE
        // (Quels profils que JE veux voir ?)
        // ====================

        // Si l'utilisateur a défini des paramètres de découverte, on les applique
        // Sinon, on n'applique aucun filtre de découverte (tous les profils visibles sont affichés)
        if ($mesParametres) {
            // Critere 5 : Genre recherché
            // Je veux voir uniquement le genre que j'ai spécifié dans mes paramètres
            if ($mesParametres->getFiltreGenre()) {
                $qb->andWhere('u.genre = :filtreGenre')
                    ->setParameter('filtreGenre', $mesParametres->getFiltreGenre());
            }

            // Critere 6 : age minimum recherché
            if ($mesParametres->getFiltreAgeMin()) {
                $dateMin = new \DateTimeImmutable('-' . $mesParametres->getFiltreAgeMin() . ' years');
                $qb->andWhere('u.dateNaissance <= :dateMin')
                    ->setParameter('dateMin', $dateMin);
            }

            // Critere 7 : age maximum recherché
            if ($mesParametres->getFiltreAgeMax()) {
                $dateMax = new \DateTimeImmutable('-' . $mesParametres->getFiltreAgeMax() . ' years');
                $qb->andWhere('u.dateNaissance >= :dateMax')
                    ->setParameter('dateMax', $dateMax);
            }

            // Critere 8 : Proximité géographique
            $distanceKm  = $mesParametres->getFiltreProximite();
            $maLatitude  = $user->getLatitude();
            $maLongitude = $user->getLongitude();

            if ($distanceKm !== null && $maLatitude !== null && $maLongitude !== null) {
                $qb->andWhere('ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:maLongitude, :maLatitude), 4326), :radius) = true') // 4326 c'est une ref de PostGIS
                   ->setParameter('maLongitude', $maLongitude)
                   ->setParameter('maLatitude', $maLatitude)
                   ->setParameter('radius', $distanceKm * 1000);
            }
        }


        $qb->orderBy('interactionPriority', 'ASC');
        $qb->addOrderBy('interactionDateLike', 'ASC');
        if ($userLat !== null && $userLon !== null) {
            $qb->addOrderBy('distance', 'ASC');
        }

        $qb->setMaxResults(20); // On limite à 20 résultats à la fois

        return $qb->getQuery()->getResult();
    }

    /**
     * Trouve des profils recommandés avec filtres manuels supplémentaires
     *
     * @param Utilisateur $user L'utilisateur connecté
     * @param array $filters Filtres manuels : distanceMax, ageMin, ageMax, genre, centresInteret[]
     * @return array Liste des profils recommandés
     */
    public function findRecommandationsFiltered(Utilisateur $user, array $filters = []): array {
        $qb = $this->createQueryBuilder('u');

        $userLat = $user->getLatitude();
        $userLon = $user->getLongitude();

        if ($userLat !== null && $userLon !== null) {
            $qb->select('u as profil', 'ST_Distance(u.location, ST_SetSRID(ST_MakePoint(:refLon, :refLat), 4326)) / 1000 as distance');
            $qb->setParameter('refLon', $userLon);
            $qb->setParameter('refLat', $userLat);
        } else {
            $qb->select('u as profil', '0 as distance');
        }

        // ====================
        // EXCLUSIONS DE BASE
        // ====================
        $qb->where('u.id != :userId')
            ->setParameter('userId', $user->getId());

        $qb->leftJoin(
            'App\Entity\Like',
            'interaction',
            'WITH',
            'interaction.cible = u AND interaction.emetteur = :currentUser'
        )
            ->setParameter('currentUser', $user)
            ->addSelect('CASE WHEN interaction.id IS NULL THEN 0 ELSE 1 END AS HIDDEN interactionPriority')
            ->addSelect('interaction.dateLike AS HIDDEN interactionDateLike')
            ->andWhere('(interaction.id IS NULL OR interaction.type = :passType)')
            ->setParameter('passType', 'PASS');

        $qb->andWhere('u.roleMetier != :roleAdmin')
            ->setParameter('roleAdmin', Utilisateur::ROLE_MODERATEUR);

        // ====================
        // FILTRES DE VISIBILITÉ (du profil cible)
        // ====================
        $qb->leftJoin('u.parametres', 'p');

        $qb->andWhere('p.visibiliteProfil != :invisible OR p.visibiliteProfil IS NULL')
            ->setParameter('invisible', ParametresUtilisateur::VISIBILITE_INVISIBLE);

        $qb->andWhere('p.visibiliteAgeMin IS NULL OR :monAge >= p.visibiliteAgeMin')
            ->andWhere('p.visibiliteAgeMax IS NULL OR :monAge <= p.visibiliteAgeMax')
            ->setParameter('monAge', $user->getAge());

        if ($user->getGenre()) {
            $qb->andWhere('p.visibiliteGenre IS NULL OR p.visibiliteGenre = :monGenre')
                ->setParameter('monGenre', $user->getGenre());
        }

        if ($userLat !== null && $userLon !== null) {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL OR ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:userLon, :userLat), 4326), (p.visibiliteDistanceMax * 1000)) = true')
                ->setParameter('userLon', $userLon)
                ->setParameter('userLat', $userLat);
        } else {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL');
        }

        // ====================
        // FILTRES MANUELS (de la page Discover)
        // ====================

        // Filtre par genre
        if (!empty($filters['genre'])) {
            $qb->andWhere('u.genre = :filtreGenre')
                ->setParameter('filtreGenre', $filters['genre']);
        }

        // Filtre par âge min
        if (!empty($filters['ageMin'])) {
            $dateMin = new \DateTimeImmutable('-' . (int)$filters['ageMin'] . ' years');
            $qb->andWhere('u.dateNaissance <= :dateMin')
                ->setParameter('dateMin', $dateMin);
        }

        // Filtre par âge max
        if (!empty($filters['ageMax'])) {
            $dateMax = new \DateTimeImmutable('-' . (int)$filters['ageMax'] . ' years');
            $qb->andWhere('u.dateNaissance >= :dateMax')
                ->setParameter('dateMax', $dateMax);
        }

        // Filtre par distance max
        if (!empty($filters['distanceMax']) && $userLat !== null && $userLon !== null) {
            $qb->andWhere('ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:filtLon, :filtLat), 4326), :filtRadius) = true')
                ->setParameter('filtLon', $userLon)
                ->setParameter('filtLat', $userLat)
                ->setParameter('filtRadius', (int)$filters['distanceMax'] * 1000);
        }

        // Filtre par centres d'intérêt
        if (!empty($filters['centresInteret']) && is_array($filters['centresInteret'])) {
            $qb->leftJoin('u.utilisateurCentresInteret', 'uci')
                ->leftJoin('uci.centreInteret', 'ci')
                ->andWhere('ci.id IN (:centresInteret)')
                ->setParameter('centresInteret', array_map('intval', $filters['centresInteret']));
        }

        // Tri par distance si possible
        $qb->orderBy('interactionPriority', 'ASC');
        $qb->addOrderBy('interactionDateLike', 'ASC');
        if ($userLat !== null && $userLon !== null) {
            $qb->addOrderBy('distance', 'ASC');
        }

        $qb->setMaxResults(20);

        return $qb->getQuery()->getResult();
    }

    public function findByStatutCompte(?string $statut): array
    {
        $qb = $this->createQueryBuilder('u')
            ->orderBy('u.id', 'DESC');

        if ($statut && $statut !== '') {
            $qb->andWhere('u.statutCompte = :statut')
                ->setParameter('statut', $statut);
        }

        return $qb->getQuery()->getResult();
    }

    public function canProfileBeSeenBy(Utilisateur $viewer, Utilisateur $target): bool
    {
        if ($viewer->getId() === null || $target->getId() === null || $viewer->getId() === $target->getId()) {
            return false;
        }

        $qb = $this->createQueryBuilder('u')
            ->select('COUNT(u.id)')
            ->leftJoin('u.parametres', 'p')
            ->where('u.id = :targetId')
            ->andWhere('u.roleMetier != :roleAdmin')
            ->andWhere('u.statutCompte = :statusActif')
            ->andWhere('p.visibiliteProfil != :invisible OR p.visibiliteProfil IS NULL')
            ->andWhere('p.visibiliteAgeMin IS NULL OR :viewerAge >= p.visibiliteAgeMin')
            ->andWhere('p.visibiliteAgeMax IS NULL OR :viewerAge <= p.visibiliteAgeMax')
            ->setParameter('targetId', $target->getId())
            ->setParameter('roleAdmin', Utilisateur::ROLE_MODERATEUR)
            ->setParameter('statusActif', Utilisateur::STATUT_ACTIF)
            ->setParameter('invisible', ParametresUtilisateur::VISIBILITE_INVISIBLE)
            ->setParameter('viewerAge', $viewer->getAge());

        if ($viewer->getGenre()) {
            $qb->andWhere('p.visibiliteGenre IS NULL OR p.visibiliteGenre = :viewerGenre')
                ->setParameter('viewerGenre', $viewer->getGenre());
        }

        $viewerLat = $viewer->getLatitude();
        $viewerLon = $viewer->getLongitude();

        if ($viewerLat !== null && $viewerLon !== null) {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL OR ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:viewerLon, :viewerLat), 4326), (p.visibiliteDistanceMax * 1000)) = true')
                ->setParameter('viewerLon', $viewerLon)
                ->setParameter('viewerLat', $viewerLat);
        } else {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL');
        }

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }
}
