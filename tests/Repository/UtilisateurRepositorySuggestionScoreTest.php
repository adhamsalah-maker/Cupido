<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\CentreInteret;
use App\Entity\Like;
use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurCentreInteret;
use App\Repository\UtilisateurRepository;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class UtilisateurRepositorySuggestionScoreTest extends WebTestCase
{
    use TestUserTrait;

    private EntityManagerInterface $em;
    private UtilisateurRepository $repository;
    private Utilisateur $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->repository = static::getContainer()->get(UtilisateurRepository::class);

        $schemaTool = new SchemaTool($this->em);
        $schemaTool->updateSchema($this->em->getMetadataFactory()->getAllMetadata());

        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable) {
                try {
                    $connection->executeStatement("DELETE FROM \"$table\"");
                } catch (\Throwable) {
                }
            }
        }

        $this->viewer = $this->createTestUser($this->em, [
            'email' => 'viewer-score@test.com',
            'prenom' => 'Viewer',
            'genre' => 'FEMME',
            'age' => 26,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
        $this->setLocation($this->viewer, 48.692054, 6.184417);
    }

    public function testFindRecommandationsOrdersProfilesByHybridScore(): void
    {
        $likedNew = $this->createCandidate('liked-new@test.com', 'LikedNew', 48.692054, 6.184417);
        $newProfile = $this->createCandidate('new-profile@test.com', 'NewProfile', 48.692054, 6.184417);
        $oldProfile = $this->createCandidate('old-profile@test.com', 'OldProfile', 48.692054, 6.184417);
        $passedProfile = $this->createCandidate('passed-profile@test.com', 'PassedProfile', 48.692054, 6.184417);

        $this->forceCreatedAt($likedNew, '-1 day');
        $this->forceCreatedAt($newProfile, '-2 days');
        $this->forceCreatedAt($oldProfile, '-20 days');
        $this->forceCreatedAt($passedProfile, '-20 days');

        $this->createLike($likedNew, $this->viewer, 'LIKE');
        $this->createLike($this->viewer, $passedProfile, 'PASS');

        $results = $this->repository->findRecommandations($this->viewer);
        $orderedIds = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertSame(
            [$likedNew->getId(), $newProfile->getId(), $oldProfile->getId(), $passedProfile->getId()],
            array_slice($orderedIds, 0, 4)
        );
    }

    public function testFindRecommandationsExcludesAlreadyLikedProfilesButKeepsPassedProfiles(): void
    {
        $likedProfile = $this->createCandidate('liked@test.com', 'LikedProfile', 48.692054, 6.184417);
        $passedProfile = $this->createCandidate('passed@test.com', 'PassedProfile', 48.692054, 6.184417);

        $this->createLike($this->viewer, $likedProfile, 'LIKE');
        $this->createLike($this->viewer, $passedProfile, 'PASS');

        $results = $this->repository->findRecommandations($this->viewer);
        $ids = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertNotContains($likedProfile->getId(), $ids);
        self::assertContains($passedProfile->getId(), $ids);
    }

    public function testFindRecommandationsAppliesDiscoveryPreferenceFilters(): void
    {
        $params = $this->ensureParams($this->viewer);
        $params->setFiltreGenre('HOMME');
        $params->setFiltreAgeMin(24);
        $params->setFiltreAgeMax(30);
        $params->setFiltreProximite(15);
        $this->em->flush();

        $matching = $this->createCandidate('matching@test.com', 'Matching', 48.700000, 6.180000, 'HOMME', 27);
        $wrongGenre = $this->createCandidate('wrong-genre@test.com', 'WrongGenre', 48.700000, 6.180000, 'FEMME', 27);
        $tooYoung = $this->createCandidate('too-young@test.com', 'TooYoung', 48.700000, 6.180000, 'HOMME', 20);
        $tooFar = $this->createCandidate('too-far@test.com', 'TooFar', 49.200000, 6.184417, 'HOMME', 27);

        $results = $this->repository->findRecommandations($this->viewer);
        $ids = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertContains($matching->getId(), $ids);
        self::assertNotContains($wrongGenre->getId(), $ids);
        self::assertNotContains($tooYoung->getId(), $ids);
        self::assertNotContains($tooFar->getId(), $ids);
    }

    public function testFindRecommandationsRespectsTargetVisibilityConstraints(): void
    {
        $invisible = $this->createCandidate('invisible@test.com', 'Invisible', 48.692054, 6.184417);
        $invisibleParams = $this->ensureParams($invisible);
        $invisibleParams->setVisibiliteProfil(ParametresUtilisateur::VISIBILITE_INVISIBLE);

        $ageRestricted = $this->createCandidate('age-restricted@test.com', 'AgeRestricted', 48.692054, 6.184417);
        $ageParams = $this->ensureParams($ageRestricted);
        $ageParams->setVisibiliteAgeMin(30);

        $genreRestricted = $this->createCandidate('genre-restricted@test.com', 'GenreRestricted', 48.692054, 6.184417);
        $genreParams = $this->ensureParams($genreRestricted);
        $genreParams->setVisibiliteGenre('HOMME');

        $distanceRestricted = $this->createCandidate('distance-restricted@test.com', 'DistanceRestricted', 48.800000, 6.184417);
        $distanceParams = $this->ensureParams($distanceRestricted);
        $distanceParams->setVisibiliteDistanceMax(5);

        $visible = $this->createCandidate('visible@test.com', 'Visible', 48.692054, 6.184417);

        $this->em->flush();

        $results = $this->repository->findRecommandations($this->viewer);
        $ids = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertNotContains($invisible->getId(), $ids);
        self::assertNotContains($ageRestricted->getId(), $ids);
        self::assertNotContains($genreRestricted->getId(), $ids);
        self::assertNotContains($distanceRestricted->getId(), $ids);
        self::assertContains($visible->getId(), $ids);
    }

    public function testFindRecommandationsUsesDistanceToBreakScoreTies(): void
    {
        $closer = $this->createCandidate('closer@test.com', 'Closer', 48.693000, 6.184417);
        $farther = $this->createCandidate('farther@test.com', 'Farther', 48.750000, 6.184417);

        $this->forceCreatedAt($closer, '-20 days');
        $this->forceCreatedAt($farther, '-20 days');

        $results = $this->repository->findRecommandations($this->viewer);
        $orderedIds = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertSame([$closer->getId(), $farther->getId()], array_slice($orderedIds, 0, 2));
        self::assertLessThan($results[1]['distance'], $results[0]['distance']);
    }

    public function testFindRecommandationsWithoutViewerLocationReturnsZeroDistanceAndRequiresUnlimitedVisibilityDistance(): void
    {
        $viewerWithoutLocation = $this->createTestUser($this->em, [
            'email' => 'viewer-nolocation@test.com',
            'prenom' => 'ViewerNoLocation',
            'genre' => 'FEMME',
            'age' => 26,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $allowed = $this->createCandidate('allowed@test.com', 'Allowed', 48.692054, 6.184417);
        $restricted = $this->createCandidate('restricted@test.com', 'Restricted', 48.692054, 6.184417);
        $restrictedParams = $this->ensureParams($restricted);
        $restrictedParams->setVisibiliteDistanceMax(10);
        $this->em->flush();

        $results = $this->repository->findRecommandations($viewerWithoutLocation);
        $ids = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertContains($allowed->getId(), $ids);
        self::assertNotContains($restricted->getId(), $ids);
        foreach ($results as $row) {
            self::assertSame(0.0, (float) $row['distance']);
        }
    }

    public function testFindRecommandationsFilteredAppliesManualFiltersIncludingInterests(): void
    {
        $sport = $this->makeCentre('Sport');
        $art = $this->makeCentre('Art');

        $matching = $this->createCandidate('filtered-match@test.com', 'FilteredMatch', 48.700000, 6.180000, 'HOMME', 27);
        $this->attachCentre($matching, $sport);

        $wrongInterest = $this->createCandidate('wrong-interest@test.com', 'WrongInterest', 48.700000, 6.180000, 'HOMME', 27);
        $this->attachCentre($wrongInterest, $art);

        $wrongAge = $this->createCandidate('wrong-age@test.com', 'WrongAge', 48.700000, 6.180000, 'HOMME', 35);
        $this->attachCentre($wrongAge, $sport);

        $wrongGenre = $this->createCandidate('wrong-genre-manual@test.com', 'WrongGenreManual', 48.700000, 6.180000, 'FEMME', 27);
        $this->attachCentre($wrongGenre, $sport);

        $results = $this->repository->findRecommandationsFiltered($this->viewer, [
            'genre' => 'HOMME',
            'ageMin' => 24,
            'ageMax' => 30,
            'distanceMax' => 15,
            'centresInteret' => [$sport->getId()],
        ]);

        $ids = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertContains($matching->getId(), $ids);
        self::assertNotContains($wrongInterest->getId(), $ids);
        self::assertNotContains($wrongAge->getId(), $ids);
        self::assertNotContains($wrongGenre->getId(), $ids);
    }

    public function testFindRecommandationsLimitsResultsToTwentyProfiles(): void
    {
        for ($i = 0; $i < 25; ++$i) {
            $this->createCandidate(
                sprintf('candidate-%d@test.com', $i),
                sprintf('Candidate%d', $i),
                48.692054 + ($i * 0.0001),
                6.184417
            );
        }

        $results = $this->repository->findRecommandations($this->viewer);

        self::assertCount(20, $results);
    }

    public function testFindRecommandationsExcludesCurrentUserAndModerators(): void
    {
        $regular = $this->createCandidate('regular@test.com', 'Regular', 48.692054, 6.184417);
        $moderator = $this->createCandidate('moderator@test.com', 'Moderator', 48.692054, 6.184417);
        $moderator->setRoleMetier(Utilisateur::ROLE_MODERATEUR);
        $this->em->flush();

        $results = $this->repository->findRecommandations($this->viewer);
        $ids = array_map(static fn (array $row): int => $row['profil']->getId(), $results);

        self::assertContains($regular->getId(), $ids);
        self::assertNotContains($this->viewer->getId(), $ids);
        self::assertNotContains($moderator->getId(), $ids);
    }

    public function testFindByStatutCompteFiltersWhenRequestedAndReturnsAllWhenEmpty(): void
    {
        $blocked = $this->createCandidate('blocked@test.com', 'Blocked', 48.692054, 6.184417);
        $blocked->setStatutCompte(Utilisateur::STATUT_BLOQUE);

        $active = $this->createCandidate('active@test.com', 'Active', 48.692054, 6.184417);
        $active->setStatutCompte(Utilisateur::STATUT_ACTIF);
        $this->em->flush();

        $blockedResults = $this->repository->findByStatutCompte(Utilisateur::STATUT_BLOQUE);
        self::assertCount(1, $blockedResults);
        self::assertSame($blocked->getId(), $blockedResults[0]->getId());

        $allResults = $this->repository->findByStatutCompte('');
        $allIds = array_map(static fn (Utilisateur $user): int => $user->getId(), $allResults);

        self::assertContains($this->viewer->getId(), $allIds);
        self::assertContains($blocked->getId(), $allIds);
        self::assertContains($active->getId(), $allIds);
    }

    public function testCanProfileBeSeenByReturnsFalseForSelfOrUnsavedUsers(): void
    {
        $target = $this->createCandidate('target-visible@test.com', 'TargetVisible', 48.692054, 6.184417);

        self::assertFalse($this->repository->canProfileBeSeenBy($this->viewer, $this->viewer));

        $unsavedViewer = new Utilisateur();
        $unsavedViewer->setDateNaissance(new \DateTimeImmutable('-25 years'));
        self::assertFalse($this->repository->canProfileBeSeenBy($unsavedViewer, $target));

        $unsavedTarget = new Utilisateur();
        $unsavedTarget->setDateNaissance(new \DateTimeImmutable('-25 years'));
        self::assertFalse($this->repository->canProfileBeSeenBy($this->viewer, $unsavedTarget));
    }

    public function testCanProfileBeSeenByAppliesVisibilityRoleStatusAndDistanceRules(): void
    {
        $visible = $this->createCandidate('target-ok@test.com', 'TargetOk', 48.692054, 6.184417);
        self::assertTrue($this->repository->canProfileBeSeenBy($this->viewer, $visible));

        $invisible = $this->createCandidate('target-invisible@test.com', 'TargetInvisible', 48.692054, 6.184417);
        $this->ensureParams($invisible)->setVisibiliteProfil(ParametresUtilisateur::VISIBILITE_INVISIBLE);

        $blocked = $this->createCandidate('target-blocked@test.com', 'TargetBlocked', 48.692054, 6.184417);
        $blocked->setStatutCompte(Utilisateur::STATUT_BLOQUE);

        $moderator = $this->createCandidate('target-moderator@test.com', 'TargetModerator', 48.692054, 6.184417);
        $moderator->setRoleMetier(Utilisateur::ROLE_MODERATEUR);

        $distanceRestricted = $this->createCandidate('target-distance@test.com', 'TargetDistance', 48.800000, 6.184417);
        $this->ensureParams($distanceRestricted)->setVisibiliteDistanceMax(5);
        $this->em->flush();

        self::assertFalse($this->repository->canProfileBeSeenBy($this->viewer, $invisible));
        self::assertFalse($this->repository->canProfileBeSeenBy($this->viewer, $blocked));
        self::assertFalse($this->repository->canProfileBeSeenBy($this->viewer, $moderator));
        self::assertFalse($this->repository->canProfileBeSeenBy($this->viewer, $distanceRestricted));

        $viewerWithoutLocation = $this->createTestUser($this->em, [
            'email' => 'viewer-visible-check@test.com',
            'prenom' => 'ViewerVisibleCheck',
            'genre' => 'FEMME',
            'age' => 26,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        self::assertTrue($this->repository->canProfileBeSeenBy($viewerWithoutLocation, $visible));
        self::assertFalse($this->repository->canProfileBeSeenBy($viewerWithoutLocation, $distanceRestricted));
    }

    private function createCandidate(
        string $email,
        string $prenom,
        float $lat,
        float $lon,
        string $genre = 'HOMME',
        int $age = 28
    ): Utilisateur {
        $user = $this->createTestUser($this->em, [
            'email' => $email,
            'prenom' => $prenom,
            'genre' => $genre,
            'age' => $age,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);

        $this->setLocation($user, $lat, $lon);

        return $user;
    }

    private function ensureParams(Utilisateur $user): ParametresUtilisateur
    {
        $params = $user->getParametres();
        if ($params instanceof ParametresUtilisateur) {
            return $params;
        }

        $params = new ParametresUtilisateur($user);
        $user->setParametres($params);
        $this->em->persist($params);
        $this->em->flush();

        return $params;
    }

    private function setLocation(Utilisateur $user, float $lat, float $lon): void
    {
        $user->setLocation(sprintf('POINT(%F %F)', $lon, $lat));
        $this->em->flush();
    }

    private function forceCreatedAt(Utilisateur $user, string $relativeDate): void
    {
        $property = new \ReflectionProperty(Utilisateur::class, 'dateCreationCompte');
        $property->setValue($user, new \DateTimeImmutable($relativeDate));
        $this->em->flush();
    }

    private function createLike(Utilisateur $emetteur, Utilisateur $cible, string $type): void
    {
        $like = new Like($emetteur, $cible);
        $like->setType($type);
        $this->em->persist($like);
        $this->em->flush();
    }

    private function makeCentre(string $nom): CentreInteret
    {
        $centre = new CentreInteret();
        $centre->setNom($nom);
        $this->em->persist($centre);
        $this->em->flush();

        return $centre;
    }

    private function attachCentre(Utilisateur $user, CentreInteret $centre): void
    {
        $uci = new UtilisateurCentreInteret($user, $centre);
        $this->em->persist($uci);
        $this->em->flush();
    }
}
