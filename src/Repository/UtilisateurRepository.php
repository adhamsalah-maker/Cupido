<?php

namespace App\Repository;

use App\Entity\Utilisateur;
use App\Entity\ParametresUtilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\QueryBuilder;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository {
    public function __construct(ManagerRegistry $registry) {
        parent::__construct($registry, Utilisateur::class);
    }

    /**
     * Trouve des profils recommandés pour l'utilisateur connecté avec l'algorithme "Scoring Hybride" et "Rotation"
     *
     * @param Utilisateur $user L'utilisateur connecté
     * @return array Liste associative des profils
     */
    public function findRecommandations(Utilisateur $user): array {
        $qb = $this->createQueryBuilder('u');

        $this->applyBaseExclusionsAndVisibilite($qb, $user);
        $this->applyDiscoveryFilters($qb, $user);
        $this->applyScoringAndRotation($qb, $user);

        $qb->setMaxResults(20);
        return $qb->getQuery()->getResult();
    }

    /**
     * Trouve des profils recommandés avec filtres manuels (Discover)
     *
     * @param Utilisateur $user L'utilisateur connecté
     * @param array $filters Filtres manuels
     * @return array Liste associative des profils
     */
    public function findRecommandationsFiltered(Utilisateur $user, array $filters = []): array {
        $qb = $this->createQueryBuilder('u');

        $this->applyBaseExclusionsAndVisibilite($qb, $user);
        $this->applyManualFilters($qb, $user, $filters);
        $this->applyScoringAndRotation($qb, $user);

        $qb->setMaxResults(20);
        return $qb->getQuery()->getResult();
    }

    private function applyBaseExclusionsAndVisibilite(QueryBuilder $qb, Utilisateur $user): void {
        // 1. Exclure mon propre profil et les admins
        $qb->where('u.id != :userId')
            ->setParameter('userId', $user->getId())
            ->andWhere('u.roleMetier != :roleAdmin')
            ->setParameter('roleAdmin', Utilisateur::ROLE_MODERATEUR);

        // 2. Gestion des interactions passées (Likes envoyés ou Pass)
        $qb->leftJoin(
            'App\Entity\Like',
            'interaction',
            'WITH',
            'interaction.cible = u AND interaction.emetteur = :currentUser'
        )
            ->setParameter('currentUser', $user);

        // Si interaction (Like) existe déjà avec le type LIKE -> on exclut
        // Si c'est un PASS, le profil n'est pas exclu (il aura un malus de score et sera affiché en dernier)
        $qb->andWhere('(interaction.id IS NULL OR interaction.type = :passType)')
            ->setParameter('passType', 'PASS');

        // 3. Filtres de Visibilité du profil cible (Ce qu'il accepte de voir)
        $qb->leftJoin('u.parametres', 'p');

        $qb->andWhere('p.visibiliteProfil != :invisible OR p.visibiliteProfil IS NULL')
            ->setParameter('invisible', ParametresUtilisateur::VISIBILITE_INVISIBLE);

        $qb->andWhere('p.visibiliteAgeMin IS NULL OR :monAge >= p.visibiliteAgeMin')
            ->andWhere('p.visibiliteAgeMax IS NULL OR :monAge <= p.visibiliteAgeMax')
            ->setParameter('monAge', $user->getAge());

        if ($user->getGenre()) {
            $qb->andWhere('p.visibiliteGenre IS NULL OR p.visibiliteGenre = :monGenre')->setParameter('monGenre', $user->getGenre());
        }

        $userLat = $user->getLatitude();
        $userLon = $user->getLongitude();

        if ($userLat !== null && $userLon !== null) {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL OR ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:userLon, :userLat), 4326), (p.visibiliteDistanceMax * 1000)) = true')
                ->setParameter('userLon', $userLon)
                ->setParameter('userLat', $userLat);
        } else {
            $qb->andWhere('p.visibiliteDistanceMax IS NULL');
        }
    }

    /**
     * @throws \DateMalformedStringException
     */
    private function applyDiscoveryFilters(QueryBuilder $qb, Utilisateur $user): void {
        $mesParametres = $user->getParametres();
        if (!$mesParametres) return;

        if ($mesParametres->getFiltreGenre()) {
            $qb->andWhere('u.genre = :filtreGenre')
                ->setParameter('filtreGenre', $mesParametres->getFiltreGenre());
        }

        if ($mesParametres->getFiltreAgeMin()) {
            $dateMin = new \DateTimeImmutable('-' . $mesParametres->getFiltreAgeMin() . ' years');
            $qb->andWhere('u.dateNaissance <= :dateMin')
                ->setParameter('dateMin', $dateMin);
        }

        if ($mesParametres->getFiltreAgeMax()) {
            $dateMax = new \DateTimeImmutable('-' . $mesParametres->getFiltreAgeMax() . ' years');
            $qb->andWhere('u.dateNaissance >= :dateMax')
                ->setParameter('dateMax', $dateMax);
        }

        $distanceKm = $mesParametres->getFiltreProximite();
        $userLat = $user->getLatitude();
        $userLon = $user->getLongitude();

        if ($distanceKm !== null && $userLat !== null && $userLon !== null) {
            $qb->andWhere('ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:maLongitude, :maLatitude), 4326), :radius) = true')
               ->setParameter('maLongitude', $userLon)
               ->setParameter('maLatitude', $userLat)
               ->setParameter('radius', $distanceKm * 1000);
        }
    }

    /**
     * @throws \DateMalformedStringException
     */
    private function applyManualFilters(QueryBuilder $qb, Utilisateur $user, array $filters): void {
        if (!empty($filters['genre'])) {
            $qb->andWhere('u.genre = :filtreGenreManual')
                ->setParameter('filtreGenreManual', $filters['genre']);
        }

        if (!empty($filters['ageMin'])) {
            $dateMin = new \DateTimeImmutable('-' . (int)$filters['ageMin'] . ' years');
            $qb->andWhere('u.dateNaissance <= :dateMinManual')
                ->setParameter('dateMinManual', $dateMin);
        }

        if (!empty($filters['ageMax'])) {
            $dateMax = new \DateTimeImmutable('-' . (int)$filters['ageMax'] . ' years');
            $qb->andWhere('u.dateNaissance >= :dateMaxManual')
                ->setParameter('dateMaxManual', $dateMax);
        }

        $userLat = $user->getLatitude();
        $userLon = $user->getLongitude();

        if (!empty($filters['distanceMax']) && $userLat !== null && $userLon !== null) {
            $qb->andWhere('ST_DWithin(u.location, ST_SetSRID(ST_MakePoint(:filtLon, :filtLat), 4326), :filtRadius) = true')
                ->setParameter('filtLon', $userLon)
                ->setParameter('filtLat', $userLat)
                ->setParameter('filtRadius', (int)$filters['distanceMax'] * 1000);
        }

        if (!empty($filters['centresInteret']) && is_array($filters['centresInteret'])) {
            $qb->leftJoin('u.utilisateurCentresInteret', 'uci')
                ->leftJoin('uci.centreInteret', 'ci')
                ->andWhere('ci.id IN (:centresInteretManual)')
                ->setParameter('centresInteretManual', array_map('intval', $filters['centresInteret']));
        }
    }

    private function applyScoringAndRotation(QueryBuilder $qb, Utilisateur $user): void {
        $userLat = $user->getLatitude();
        $userLon = $user->getLongitude();

        $qb->select('u as profil');

        if ($userLat !== null && $userLon !== null) {
            $distanceRawExpr = 'ST_Distance(u.location, ST_SetSRID(ST_MakePoint(:refLon, :refLat), 4326)) / 1000';
            $qb->addSelect('(' . $distanceRawExpr . ') as distance');
            $qb->setParameter('refLon', $userLon);
            $qb->setParameter('refLat', $userLat);

            // Le malus de distance (0.5 point en moins par kilometre)
            $scoreDistance = '- ((' . $distanceRawExpr . ') * 0.5)';
        } else {
            $qb->addSelect('0 as distance');
            $scoreDistance = ' + 0';
        }

        // CALCUL DU SCORE HYBRIDE
        // On donne un score de base de 100
        $scoreExpr = '100';

        // 1. Bonus : M'a déjà liké (+ 20 points)
        $qb->leftJoin(
            'App\Entity\Like',
            'like_recu',
            'WITH',
            'like_recu.emetteur = u AND like_recu.cible = :currentUser AND like_recu.type = :likeType'
        )
            ->setParameter('likeType', 'LIKE');
        $scoreExpr .= ' + (CASE WHEN like_recu.id IS NOT NULL THEN 20 ELSE 0 END)';

        // 2. Bonus : Nouveau Profil (+ 15 points) -> Créé il y a moins de 7 jours
        $dateNouveau = new \DateTimeImmutable('-7 days');
        $qb->setParameter('dateNouveau', $dateNouveau);
        $scoreExpr .= ' + (CASE WHEN u.dateCreationCompte > :dateNouveau THEN 15 ELSE 0 END)';

        // 3. Malus (Rotation) : "Seconde chance" (- 50 points) -> On l'avait mis en PASS
        $scoreExpr .= ' + (CASE WHEN interaction.id IS NOT NULL THEN -50 ELSE 0 END)';

        // 4. Malus : Eloignement géographique
        $scoreExpr .= ' ' . $scoreDistance;

        // -> On rajoute le score dans le select pour pouvoir trier facilement
        $qb->addSelect('(' . $scoreExpr . ') as score_hybrid');

        // TRI FINAL
        // On trie du meilleur score au pire ! Les profils pertinents + proches d'abord.
        $qb->orderBy('score_hybrid', 'DESC');

        // S'il y a égalité (score identique), on départage par la distance.
        $qb->addOrderBy('distance', 'ASC');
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
