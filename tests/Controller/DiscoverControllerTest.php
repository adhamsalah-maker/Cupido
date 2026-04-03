<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\CentreInteret;
use App\Entity\Like;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurCentreInteret;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Tests fonctionnels du contrôleur de découverte de profils. */
final class DiscoverControllerTest extends WebTestCase {
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Utilisateur $alice;

    protected function setUp(): void {
        parent::setUp();

        $this->client = static::createClient();
        $this->em     = static::getContainer()->get(EntityManagerInterface::class);

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->updateSchema($metadata);

        foreach (['user_like', 'notification', 'message', 'conversation', 'utilisateur'] as $table) {
            try {
                $this->em->getConnection()->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable) {}
        }
        try {
            $this->em->getConnection()->executeStatement('TRUNCATE TABLE centre_interet RESTART IDENTITY CASCADE');
        } catch (\Throwable) {}

        $this->em->clear();

        $this->alice = $this->createTestUser($this->em, [
            'email'  => 'alice@test.com',
            'prenom' => 'Alice',
            'genre'  => 'FEMME',
            'age'    => 25,
        ]);
    }

    private function setLocation(Utilisateur $u, float $lat, float $lon): void {
        $this->em->getConnection()->executeStatement(
            'UPDATE utilisateur SET location = ST_SetSRID(ST_MakePoint(:lon, :lat), 4326) WHERE id_utilisateur = :id',
            ['lon' => $lon, 'lat' => $lat, 'id' => $u->getId()]
        );
        $this->em->refresh($u);
    }

    private function postFilter(array $filters = []): array {
        $this->em->clear();

        $this->client->request(
            'POST',
            '/discover/filter',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($filters)
        );

        return json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function makeCentre(string $nom): CentreInteret {
        $ci = new CentreInteret();
        $ci->setNom($nom);
        $this->em->persist($ci);
        $this->em->flush();

        return $ci;
    }

    private function attachCentre(Utilisateur $u, CentreInteret $ci): void {
        $uci = new UtilisateurCentreInteret($u, $ci);
        $this->em->persist($uci);
        $this->em->flush();
    }

    // Authentification

    public function testDiscoverPageRedirectsUnauthenticated(): void {
        $this->client->request('GET', '/discover');
        $this->assertResponseRedirects('/signin');
    }

    public function testFilterRedirectsUnauthenticated(): void {
        $this->client->request(
            'POST', '/discover/filter', [], [],
            ['CONTENT_TYPE' => 'application/json'], '{}'
        );
        $this->assertResponseRedirects('/signin');
    }

    // Accès à /discover

    public function testDiscoverPageReturns200(): void {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/discover');
        $this->assertResponseIsSuccessful();
    }

    public function testDiscoverPageContainsFilterUI(): void {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/discover');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#filters-panel');
    }

    public function testDiscoverPageContainsPassLoopScript(): void {
        $this->createTestUser($this->em, [
            'email' => 'bob-loop@test.com',
            'prenom' => 'BobLoop',
            'genre' => 'HOMME',
            'age' => 28,
        ]);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString("if (action === 'pass')", $content);
        $this->assertStringContainsString('container.appendChild(card);', $content);
    }

    public function testDiscoverPageContainsProfileAndReportLinks(): void {
        $target = $this->createTestUser($this->em, [
            'email' => 'bob-links@test.com',
            'prenom' => 'BobLinks',
            'genre' => 'HOMME',
            'age' => 28,
        ]);

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('/profil/' . $target->getId(), $content);
        $this->assertStringContainsString('/profil/' . $target->getId() . '/signaler', $content);
    }

    public function testDiscoverDistanceSliderSupportsInfiniteValue(): void {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('id="filter-distance"', $content);
        $this->assertStringContainsString('max="201"', $content);
        $this->assertStringContainsString('Infini', $content);
    }

    public function testDiscoverFilteredCardsKeepInitialFallbackAvatar(): void {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString("charAt(0) || '?').toUpperCase()", $content);
        $this->assertStringContainsString('function escapeHtml(value)', $content);
        $this->assertStringContainsString('text-9xl font-black text-gray-400 uppercase', $content);
    }

    public function testDiscoverPageKeepsPassedProfileAfterUntouchedOnes(): void {
        $fresh = $this->createTestUser($this->em, [
            'email' => 'fresh-discover@test.com',
            'prenom' => 'FreshDiscover',
            'genre' => 'HOMME',
            'age' => 28,
        ]);
        $passed = $this->createTestUser($this->em, [
            'email' => 'passed-discover@test.com',
            'prenom' => 'PassedDiscover',
            'genre' => 'HOMME',
            'age' => 29,
        ]);

        $pass = new Like($this->alice, $passed);
        $pass->setType('PASS');
        $this->em->persist($pass);
        $this->em->flush();

        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $freshPos = strpos($content, $fresh->getPrenom());
        $passedPos = strpos($content, $passed->getPrenom());

        $this->assertNotFalse($freshPos);
        $this->assertNotFalse($passedPos);
        $this->assertGreaterThan($freshPos, $passedPos);
    }

    // Structure de la réponse

    public function testFilterReturns200WithJsonArray(): void {
        $this->client->loginUser($this->alice);
        $this->client->request(
            'POST', '/discover/filter', [], [],
            ['CONTENT_TYPE' => 'application/json'], '{}'
        );
        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertIsArray($data);
    }

    public function testFilterResponseItemHasExpectedFields(): void {
        $this->createTestUser($this->em, [
            'prenom' => 'Bob',
            'email'  => 'bob@test.com',
            'genre'  => 'HOMME',
            'age'    => 28,
            'ville'  => 'Paris',
        ]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertNotEmpty($data);
        $item = $data[0];
        $this->assertArrayHasKey('id', $item);
        $this->assertArrayHasKey('prenom', $item);
        $this->assertArrayHasKey('age', $item);
        $this->assertArrayHasKey('genre', $item);
        $this->assertArrayHasKey('ville', $item);
        $this->assertArrayHasKey('distance', $item);
        $this->assertArrayHasKey('photos', $item);
        $this->assertArrayHasKey('centresInteret', $item);
    }

    public function testFilterWithNoFiltersReturnsAllVisibleProfiles(): void {
        $b1 = $this->createTestUser($this->em, ['email' => 'b1@test.com', 'prenom' => 'Bob1', 'genre' => 'HOMME', 'age' => 25]);
        $b2 = $this->createTestUser($this->em, ['email' => 'b2@test.com', 'prenom' => 'Bob2', 'genre' => 'HOMME', 'age' => 26]);
        $b3 = $this->createTestUser($this->em, ['email' => 'b3@test.com', 'prenom' => 'Bob3', 'genre' => 'HOMME', 'age' => 27]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $ids = array_column($data, 'id');
        $this->assertContains($b1->getId(), $ids);
        $this->assertContains($b2->getId(), $ids);
        $this->assertContains($b3->getId(), $ids);
    }

    public function testFilterWithMalformedJsonBodyFallsBackToNoFilters(): void {
        $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $this->client->request(
            'POST', '/discover/filter', [], [],
            ['CONTENT_TYPE' => 'application/json'], 'NOT_VALID_JSON'
        );
        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertIsArray($data);
    }

    //  Filtre par genre

    public function testFilterByGenreReturnsOnlyMatchingGender(): void {
        $homme = $this->createTestUser($this->em, ['email' => 'h@test.com', 'prenom' => 'Henri', 'genre' => 'HOMME', 'age' => 28]);
        $femme = $this->createTestUser($this->em, ['email' => 'f@test.com',  'prenom' => 'Flora',  'genre' => 'FEMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['genre' => 'HOMME']);

        $ids = array_column($data, 'id');
        $this->assertContains($homme->getId(), $ids);
        $this->assertNotContains($femme->getId(), $ids);
    }

    public function testFilterByGenreFemmeReturnsOnlyFemme(): void {
        $homme = $this->createTestUser($this->em, ['email' => 'h@test.com',  'prenom' => 'Henri',  'genre' => 'HOMME', 'age' => 28]);
        $femme = $this->createTestUser($this->em, ['email' => 'f2@test.com', 'prenom' => 'Flora2', 'genre' => 'FEMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['genre' => 'FEMME']);

        $ids = array_column($data, 'id');
        $this->assertNotContains($homme->getId(), $ids);
        $this->assertContains($femme->getId(), $ids);
    }

    public function testFilterByGenreNoMatchReturnsEmpty(): void {
        $this->createTestUser($this->em, ['email' => 'h@test.com', 'prenom' => 'Henri', 'genre' => 'HOMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['genre' => 'AUTRE']);

        $this->assertEmpty($data);
    }

    public function testFilterWithNullGenreReturnsAllGenders(): void {
        $homme = $this->createTestUser($this->em, ['email' => 'h@test.com',  'prenom' => 'Henri',  'genre' => 'HOMME', 'age' => 28]);
        $femme = $this->createTestUser($this->em, ['email' => 'f2@test.com', 'prenom' => 'Flora2', 'genre' => 'FEMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter([]);

        $ids = array_column($data, 'id');
        $this->assertContains($homme->getId(), $ids);
        $this->assertContains($femme->getId(), $ids);
    }

    // Filtre par âge

    public function testFilterAgeMinExcludesTooYoungProfiles(): void {
        $young = $this->createTestUser($this->em, ['email' => 'y@test.com', 'prenom' => 'Young', 'genre' => 'HOMME', 'age' => 22]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['ageMin' => 25]);

        $this->assertNotContains($young->getId(), array_column($data, 'id'));
    }

    public function testFilterAgeMaxExcludesTooOldProfiles(): void {
        $old = $this->createTestUser($this->em, ['email' => 'o@test.com', 'prenom' => 'Older', 'genre' => 'HOMME', 'age' => 40]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['ageMax' => 30]);

        $this->assertNotContains($old->getId(), array_column($data, 'id'));
    }

    public function testFilterAgeRangeKeepsOnlyProfilesWithinRange(): void {
        $young = $this->createTestUser($this->em, ['email' => 'y@test.com', 'prenom' => 'Young',  'genre' => 'HOMME', 'age' => 22]);
        $mid   = $this->createTestUser($this->em, ['email' => 'm@test.com', 'prenom' => 'Middle', 'genre' => 'HOMME', 'age' => 27]);
        $old   = $this->createTestUser($this->em, ['email' => 'o@test.com', 'prenom' => 'Older',  'genre' => 'HOMME', 'age' => 40]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['ageMin' => 25, 'ageMax' => 30]);

        $ids = array_column($data, 'id');
        $this->assertContains($mid->getId(), $ids);
        $this->assertNotContains($young->getId(), $ids);
        $this->assertNotContains($old->getId(), $ids);
    }

    public function testFilterBoundaryAgeExactlyAtMinIsIncluded(): void {
        $exact = $this->createTestUser($this->em, ['email' => 'e@test.com', 'prenom' => 'Exact', 'genre' => 'HOMME', 'age' => 25]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['ageMin' => 25]);

        $this->assertContains($exact->getId(), array_column($data, 'id'));
    }

    public function testFilterBoundaryAgeExactlyAtMaxIsIncluded(): void {
        $exact = $this->createTestUser($this->em, ['email' => 'e@test.com', 'prenom' => 'Exact', 'genre' => 'HOMME', 'age' => 30]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['ageMax' => 30]);

        $this->assertContains($exact->getId(), array_column($data, 'id'));
    }

    public function testFilterImpossibleAgeRangeReturnsEmpty(): void {
        $this->createTestUser($this->em, ['email' => 'b@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['ageMin' => 40, 'ageMax' => 20]);

        $this->assertEmpty($data);
    }

    // Filtre par distance

    public function testFilterByDistanceExcludesFarAwayProfiles(): void {
        $this->setLocation($this->alice, 48.8566, 2.3522);

        $bob = $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);
        $this->setLocation($bob, 45.764, 4.836);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['distanceMax' => 50]);

        $this->assertNotContains($bob->getId(), array_column($data, 'id'));
    }

    public function testFilterByDistanceIncludesProfileWithinRadius(): void {
        $this->setLocation($this->alice, 48.8566, 2.3522); // paris

        $bob = $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);
        $this->setLocation($bob, 48.900, 2.350);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['distanceMax' => 50]);

        $this->assertContains($bob->getId(), array_column($data, 'id'));
    }

    public function testFilterDistanceIsIgnoredWhenSearcherHasNoLocation(): void {
        $bob = $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);
        $this->setLocation($bob, 45.764, 4.836);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['distanceMax' => 1]);

        $this->assertContains($bob->getId(), array_column($data, 'id'));
    }

    public function testFilterDistanceResponseIncludesNumericDistanceField(): void {
        $this->setLocation($this->alice, 48.8566, 2.3522);

        $bob = $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);
        $this->setLocation($bob, 48.900, 2.350);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertNotEmpty($data);
        $item = $data[0];
        $this->assertArrayHasKey('distance', $item);
        $this->assertIsNumeric($item['distance']);
    }

    public function testFilterDistanceIsOrderedByProximityAscending(): void {
        $this->setLocation($this->alice, 48.8566, 2.3522);

        $bob = $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);
        $this->setLocation($bob, 48.900, 2.350);

        $charlie = $this->createTestUser($this->em, ['email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30]);
        $this->setLocation($charlie, 49.258, 2.350);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $ids        = array_column($data, 'id');
        $bobPos     = array_search($bob->getId(), $ids, true);
        $charliePos = array_search($charlie->getId(), $ids, true);

        $this->assertLessThan($charliePos, $bobPos, 'Bob (closer) should appear before Charlie');
    }

    // Filtre par centres d'intérêt

    public function testFilterByCentreInteretReturnsOnlyMatchingProfiles(): void {
        $music = $this->makeCentre('Musique');

        $bob     = $this->createTestUser($this->em, ['email' => 'bob@test.com',     'prenom' => 'Bob',     'genre' => 'HOMME', 'age' => 28]);
        $charlie = $this->createTestUser($this->em, ['email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30]);

        $this->attachCentre($bob, $music);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['centresInteret' => [$music->getId()]]);

        $ids = array_column($data, 'id');
        $this->assertContains($bob->getId(), $ids);
        $this->assertNotContains($charlie->getId(), $ids);
    }

    public function testFilterByCentreInteretResponseIncludesCentreNames(): void {
        $music = $this->makeCentre('Musique');
        $bob   = $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);
        $this->attachCentre($bob, $music);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['centresInteret' => [$music->getId()]]);

        $this->assertNotEmpty($data);
        $this->assertContains('Musique', $data[0]['centresInteret']);
    }

    public function testFilterByMultipleCentresReturnsProfilesMatchingAny(): void {
        $music = $this->makeCentre('Musique');
        $sport = $this->makeCentre('Sport');

        $bob     = $this->createTestUser($this->em, ['email' => 'bob@test.com',     'prenom' => 'Bob',     'genre' => 'HOMME', 'age' => 28]);
        $charlie = $this->createTestUser($this->em, ['email' => 'charlie@test.com', 'prenom' => 'Charlie', 'genre' => 'HOMME', 'age' => 30]);

        $this->attachCentre($bob, $music);
        $this->attachCentre($charlie, $sport);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['centresInteret' => [$music->getId(), $sport->getId()]]);

        $ids = array_column($data, 'id');
        $this->assertContains($bob->getId(), $ids);
        $this->assertContains($charlie->getId(), $ids);
    }

    public function testFilterByCentreInteretUnknownIdReturnsEmpty(): void {
        $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['centresInteret' => [999999]]);

        $this->assertEmpty($data);
    }

    // Règles d'exclusion et de priorité

    public function testFilterExcludesOwnProfile(): void {
        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertNotContains($this->alice->getId(), array_column($data, 'id'));
    }

    public function testFilterExcludesAlreadyLikedProfiles(): void {
        $bob  = $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);
        $like = new Like($this->alice, $bob);
        $this->em->persist($like);
        $this->em->flush();

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertNotContains($bob->getId(), array_column($data, 'id'));
    }

    public function testFilterKeepsAlreadyPassedProfilesAtEnd(): void {
        $fresh = $this->createTestUser($this->em, ['email' => 'fresh@test.com', 'prenom' => 'Fresh', 'genre' => 'HOMME', 'age' => 27]);
        $passed = $this->createTestUser($this->em, ['email' => 'passed@test.com', 'prenom' => 'Passed', 'genre' => 'HOMME', 'age' => 28]);
        $pass = new Like($this->alice, $passed);
        $pass->setType('PASS');
        $this->em->persist($pass);
        $this->em->flush();

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();
        $ids = array_column($data, 'id');
        $freshPos = array_search($fresh->getId(), $ids, true);
        $passedPos = array_search($passed->getId(), $ids, true);

        $this->assertContains($fresh->getId(), $ids);
        $this->assertContains($passed->getId(), $ids);
        $this->assertIsInt($freshPos);
        $this->assertIsInt($passedPos);
        $this->assertGreaterThan($freshPos, $passedPos);
    }

    public function testFilterExcludesModerators(): void {
        $mod = $this->createTestUser($this->em, [
            'email'      => 'mod@test.com',
            'prenom'     => 'Moderator',
            'genre'      => 'HOMME',
            'age'        => 28,
            'roleMetier' => Utilisateur::ROLE_MODERATEUR,
        ]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertNotContains($mod->getId(), array_column($data, 'id'));
    }

    public function testFilterExcludesInvisibleProfiles(): void {
        $this->setLocation($this->alice, 48.8566, 2.3522);

        $invisible = $this->createTestUser($this->em, [
            'email'            => 'inv@test.com',
            'prenom'           => 'Invisible',
            'genre'            => 'HOMME',
            'age'              => 28,
            'statutVisibilite' => false,
        ]);
        $this->setLocation($invisible, 48.860, 2.355);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertNotContains($invisible->getId(), array_column($data, 'id'));
    }

    //Filtres combinés

    public function testFilterCombinesGenreAndAgeRange(): void {
        $target = $this->createTestUser($this->em, ['email' => 'target@test.com', 'prenom' => 'Target', 'genre' => 'HOMME', 'age' => 27]);
        $wrongG = $this->createTestUser($this->em, ['email' => 'wg@test.com',     'prenom' => 'WrongG', 'genre' => 'FEMME', 'age' => 27]);
        $wrongA = $this->createTestUser($this->em, ['email' => 'wa@test.com',     'prenom' => 'WrongA', 'genre' => 'HOMME', 'age' => 40]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['genre' => 'HOMME', 'ageMin' => 25, 'ageMax' => 30]);

        $ids = array_column($data, 'id');
        $this->assertContains($target->getId(), $ids);
        $this->assertNotContains($wrongG->getId(), $ids);
        $this->assertNotContains($wrongA->getId(), $ids);
    }

    public function testFilterCombinesGenreAgeAndDistance(): void {
        $this->setLocation($this->alice, 48.8566, 2.3522);

        $near = $this->createTestUser($this->em, ['email' => 'near@test.com', 'prenom' => 'Near', 'genre' => 'HOMME', 'age' => 27]);
        $this->setLocation($near, 48.900, 2.350);

        $far = $this->createTestUser($this->em, ['email' => 'far@test.com', 'prenom' => 'Far', 'genre' => 'HOMME', 'age' => 27]);
        $this->setLocation($far, 45.764, 4.836);

        $wrongG = $this->createTestUser($this->em, ['email' => 'wg@test.com', 'prenom' => 'WrongG', 'genre' => 'FEMME', 'age' => 27]);
        $this->setLocation($wrongG, 48.900, 2.350);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['genre' => 'HOMME', 'ageMin' => 25, 'ageMax' => 30, 'distanceMax' => 50]);

        $ids = array_column($data, 'id');
        $this->assertContains($near->getId(), $ids);
        $this->assertNotContains($far->getId(), $ids);
        $this->assertNotContains($wrongG->getId(), $ids);
    }

    public function testFilterCombinesGenreAndCentreInteret(): void {
        $music = $this->makeCentre('Musique');

        $target  = $this->createTestUser($this->em, ['email' => 'target@test.com', 'prenom' => 'Target',  'genre' => 'HOMME', 'age' => 28]);
        $noMusic = $this->createTestUser($this->em, ['email' => 'nm@test.com',     'prenom' => 'NoMusic', 'genre' => 'HOMME', 'age' => 28]);
        $wrongG  = $this->createTestUser($this->em, ['email' => 'wg@test.com',     'prenom' => 'WrongG',  'genre' => 'FEMME', 'age' => 28]);

        $this->attachCentre($target, $music);
        $this->attachCentre($wrongG, $music);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['genre' => 'HOMME', 'centresInteret' => [$music->getId()]]);

        $ids = array_column($data, 'id');
        $this->assertContains($target->getId(), $ids);
        $this->assertNotContains($noMusic->getId(), $ids);
        $this->assertNotContains($wrongG->getId(), $ids);
    }

    // Cas limites

    public function testFilterWithNoUsersReturnsEmptyArray(): void {
        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertEmpty($data);
    }

    public function testFilterReturnsAtMost20Results(): void {
        for ($i = 0; $i < 25; $i++) {
            $this->createTestUser($this->em, [
                'email'  => "bulk{$i}@test.com",
                'prenom' => "Bulk{$i}",
                'genre'  => 'HOMME',
                'age'    => 25 + ($i % 10),
            ]);
        }

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertLessThanOrEqual(20, count($data));
    }

    public function testFilterResultIdsAreAllDistinct(): void {
        $music = $this->makeCentre('Jazz');
        for ($i = 0; $i < 5; $i++) {
            $u = $this->createTestUser($this->em, [
                'email'  => "dist{$i}@test.com",
                'prenom' => "Dist{$i}",
                'genre'  => 'HOMME',
                'age'    => 25 + $i,
            ]);
            $this->attachCentre($u, $music);
        }

        $this->client->loginUser($this->alice);
        $data = $this->postFilter(['centresInteret' => [$music->getId()]]);

        $ids = array_column($data, 'id');
        $this->assertSame(count($ids), count(array_unique($ids)), 'Each profile must appear exactly once');
    }

    public function testFilterCentresInteretFieldIsAlwaysArray(): void {
        $this->createTestUser($this->em, ['email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28]);

        $this->client->loginUser($this->alice);
        $data = $this->postFilter();

        $this->assertNotEmpty($data);
        $this->assertIsArray($data[0]['centresInteret']);
    }
}
