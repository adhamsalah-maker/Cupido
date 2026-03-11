<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\CentreInteret;
use App\Entity\Like;
use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Entity\UtilisateurCentreInteret;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels : « Consulter le détail d'un profil :
 *   afficher informations et photos (uniquement si autorisé par la visibilité) »
 */
final class ConsulterDetailProfilTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Utilisateur $viewer; // l'utilisateur qui consulte

    // ========================================================================
    //  SET UP
    // ========================================================================

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->em     = static::getContainer()->get(EntityManagerInterface::class);

        // Nettoyage complet de la base
        $connection = $this->em->getConnection();
        $tables     = $connection->createSchemaManager()->listTableNames();
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable $e) {
                try {
                    $connection->executeStatement("DELETE FROM \"$table\"");
                } catch (\Throwable $innerE) {}
            }
        }

        $this->em->clear();

        // Utilisateur « viewer » qui consulte les profils
        $this->viewer = $this->createTestUser($this->em, [
            'email'  => 'viewer@test.com',
            'prenom' => 'Viewer',
            'genre'  => 'HOMME',
            'age'    => 25,
        ]);
    }

    // ========================================================================
    //  HELPERS
    // ========================================================================

    /** Appelle POST /discover/filter et renvoie le tableau JSON décodé. */
    private function postFilter(array $filters = []): array
    {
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

    /** Cherche un profil par son id dans le résultat du filtre. */
    private function findProfileInResults(array $results, int $id): ?array
    {
        foreach ($results as $item) {
            if ($item['id'] === $id) {
                return $item;
            }
        }
        return null;
    }

    /** Crée un CentreInteret et le persiste. */
    private function makeCentre(string $nom): CentreInteret
    {
        $ci = new CentreInteret();
        $ci->setNom($nom);
        $this->em->persist($ci);
        $this->em->flush();
        return $ci;
    }

    /** Attache un centre d'intérêt à un utilisateur. */
    private function attachCentre(Utilisateur $u, CentreInteret $ci): void
    {
        $uci = new UtilisateurCentreInteret($u, $ci);
        $this->em->persist($uci);
        $this->em->flush();
    }

    /** Positionne la géolocalisation d'un utilisateur. */
    private function setLocation(Utilisateur $u, float $lat, float $lon): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE utilisateur SET location = ST_SetSRID(ST_MakePoint(:lon, :lat), 4326) WHERE id_utilisateur = :id',
            ['lon' => $lon, 'lat' => $lat, 'id' => $u->getId()]
        );
        $this->em->refresh($u);
    }

    // ========================================================================
    //  1. AUTHENTIFICATION
    // ========================================================================

    public function testDiscoverPageRedirectsWhenNotAuthenticated(): void
    {
        $this->client->request('GET', '/discover');
        $this->assertResponseRedirects('/signin');
    }

    public function testFilterEndpointRedirectsWhenNotAuthenticated(): void
    {
        $this->client->request(
            'POST', '/discover/filter', [], [],
            ['CONTENT_TYPE' => 'application/json'], '{}'
        );
        $this->assertResponseRedirects('/signin');
    }

    // ========================================================================
    //  2. ACCÈS À LA PAGE DISCOVER (affichage HTML des détails)
    // ========================================================================

    public function testDiscoverPageReturns200WhenAuthenticated(): void
    {
        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');
        $this->assertResponseIsSuccessful();
    }

    public function testDiscoverPageShowsProfilePrenom(): void
    {
        $this->createTestUser($this->em, [
            'email'  => 'bob@test.com',
            'prenom' => 'Bob',
            'genre'  => 'HOMME',
            'age'    => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $crawler = $this->client->request('GET', '/discover');
        $this->assertResponseIsSuccessful();

        $this->assertStringContainsString('Bob', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsProfileAge(): void
    {
        $this->createTestUser($this->em, [
            'email'  => 'bob@test.com',
            'prenom' => 'Bob',
            'genre'  => 'HOMME',
            'age'    => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('28', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsProfileGenre(): void
    {
        $this->createTestUser($this->em, [
            'email'  => 'bob@test.com',
            'prenom' => 'Bob',
            'genre'  => 'HOMME',
            'age'    => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('HOMME', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsProfileVille(): void
    {
        $this->createTestUser($this->em, [
            'email'  => 'bob@test.com',
            'prenom' => 'Bob',
            'genre'  => 'HOMME',
            'age'    => 28,
            'ville'  => 'Lyon',
        ]);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('Lyon', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsProfileDescription(): void
    {
        $this->createTestUser($this->em, [
            'email'       => 'bob@test.com',
            'prenom'      => 'Bob',
            'genre'       => 'HOMME',
            'age'         => 28,
            'description' => 'Je suis un passionné de randonnée',
        ]);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('Je suis un passionné de randonnée', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsCentresInteret(): void
    {
        $bob   = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $sport = $this->makeCentre('Sport');
        $this->attachCentre($bob, $sport);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('Sport', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsDistance(): void
    {
        $this->setLocation($this->viewer, 48.8566, 2.3522); // Paris

        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $this->setLocation($bob, 48.900, 2.350);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        // Le template affiche "À X km"
        $this->assertStringContainsString('km', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsFallbackInitialWhenNoPhoto(): void
    {
        $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $crawler = $this->client->request('GET', '/discover');

        // Sans photo, le template affiche la première lettre du prénom en majuscule
        $initials = $crawler->filter('span.text-9xl');
        $this->assertGreaterThan(0, $initials->count());
        $this->assertSame('B', trim($initials->first()->text()));
    }

    public function testDiscoverPageShowsDefaultDescriptionWhenEmpty(): void
    {
        $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('Biographie vide...', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageContainsExpandButton(): void
    {
        $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $crawler = $this->client->request('GET', '/discover');

        // Le bouton d'expansion est présent (classe btn-expand)
        $this->assertSelectorExists('.btn-expand');
    }

    public function testDiscoverPageShowsNoProfileMessageWhenEmpty(): void
    {
        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('Aucun profil', $this->client->getResponse()->getContent());
    }

    // ========================================================================
    //  3. STRUCTURE DE LA RÉPONSE JSON (détail du profil)
    // ========================================================================

    public function testFilterResponseContainsAllProfileDetailFields(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email'       => 'bob@test.com',
            'prenom'      => 'Bob',
            'genre'       => 'HOMME',
            'age'         => 28,
            'ville'       => 'Paris',
            'description' => 'Hello world',
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotEmpty($data);
        $item = $data[0];

        // Tous les champs de détail doivent être présents
        $this->assertArrayHasKey('id', $item);
        $this->assertArrayHasKey('prenom', $item);
        $this->assertArrayHasKey('age', $item);
        $this->assertArrayHasKey('genre', $item);
        $this->assertArrayHasKey('ville', $item);
        $this->assertArrayHasKey('description', $item);
        $this->assertArrayHasKey('distance', $item);
        $this->assertArrayHasKey('photos', $item);
        $this->assertArrayHasKey('centresInteret', $item);
    }

    public function testFilterResponseFieldsHaveCorrectValues(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email'       => 'bob@test.com',
            'prenom'      => 'Bob',
            'genre'       => 'HOMME',
            'age'         => 28,
            'ville'       => 'Marseille',
            'description' => 'Bonjour à tous',
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile, 'Bob doit apparaître dans les résultats');

        $this->assertSame('Bob', $profile['prenom']);
        $this->assertSame(28, $profile['age']);
        $this->assertSame('HOMME', $profile['genre']);
        $this->assertSame('Marseille', $profile['ville']);
        $this->assertSame('Bonjour à tous', $profile['description']);
    }

    public function testFilterResponsePhotosFieldIsArray(): void
    {
        $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotEmpty($data);
        $this->assertIsArray($data[0]['photos']);
    }

    public function testFilterResponseCentresInteretFieldIsArray(): void
    {
        $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotEmpty($data);
        $this->assertIsArray($data[0]['centresInteret']);
    }

    public function testFilterResponsePhotosContainsUploadedFilenames(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        // Simuler des photos enregistrées en base
        $bob->setPhotos(['photo1.jpg', 'photo2.jpg']);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertCount(2, $profile['photos']);
        $this->assertContains('photo1.jpg', $profile['photos']);
        $this->assertContains('photo2.jpg', $profile['photos']);
    }

    public function testFilterResponsePhotosIsEmptyWhenNoPhotos(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertEmpty($profile['photos']);
    }

    public function testFilterResponseCentresInteretContainsNames(): void
    {
        $bob   = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $music = $this->makeCentre('Musique');
        $sport = $this->makeCentre('Sport');
        $this->attachCentre($bob, $music);
        $this->attachCentre($bob, $sport);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertContains('Musique', $profile['centresInteret']);
        $this->assertContains('Sport', $profile['centresInteret']);
    }

    public function testFilterResponseCentresInteretIsEmptyWhenNone(): void
    {
        $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotEmpty($data);
        $this->assertEmpty($data[0]['centresInteret']);
    }

    public function testFilterResponseDistanceIsNumeric(): void
    {
        $this->setLocation($this->viewer, 48.8566, 2.3522);

        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $this->setLocation($bob, 48.900, 2.350);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertIsNumeric($profile['distance']);
    }

    public function testFilterResponseDefaultGenreIsNA(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'age' => 28,
        ]);
        // Supprimer le genre
        $bob->setGenre(null);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertSame('N/A', $profile['genre']);
    }

    public function testFilterResponseDefaultVilleIsInconnu(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        // Pas de ville définie → doit être 'Inconnu'
        $bob->setVille(null);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertSame('Inconnu', $profile['ville']);
    }

    public function testFilterResponseDefaultDescriptionWhenNull(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $bob->setDescription(null);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertSame('Biographie vide...', $profile['description']);
    }

    // ========================================================================
    //  4. VISIBILITÉ – Profil INVISIBLE
    // ========================================================================

    public function testInvisibleProfileIsNotVisibleInDiscover(): void
    {
        $invisible = $this->createTestUser($this->em, [
            'email'            => 'ghost@test.com',
            'prenom'           => 'Ghost',
            'genre'            => 'HOMME',
            'age'              => 30,
            'statutVisibilite' => false,
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($invisible->getId(), array_column($data, 'id'));
    }

    public function testInvisibleProfileIsNotVisibleOnPage(): void
    {
        $this->createTestUser($this->em, [
            'email'            => 'ghost@test.com',
            'prenom'           => 'GhostUser',
            'genre'            => 'HOMME',
            'age'              => 30,
            'statutVisibilite' => false,
        ]);

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringNotContainsString('GhostUser', $this->client->getResponse()->getContent());
    }

    public function testVisibleProfileIsShownInDiscover(): void
    {
        $visible = $this->createTestUser($this->em, [
            'email'            => 'visible@test.com',
            'prenom'           => 'Visible',
            'genre'            => 'FEMME',
            'age'              => 26,
        ]);

        // Paramètres explicites : visible par tous, pas de restriction distance
        $parametres = new ParametresUtilisateur($visible);
        $parametres->setVisibiliteProfil(ParametresUtilisateur::VISIBILITE_TOUT_LE_MONDE);
        $parametres->setVisibiliteDistanceMax(null);
        $visible->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertContains($visible->getId(), array_column($data, 'id'));
    }

    // ========================================================================
    //  5. VISIBILITÉ – Restriction par ÂGE
    // ========================================================================

    public function testProfileHiddenWhenViewerTooYoungForVisibiliteAgeMin(): void
    {
        // Target exige que les viewers aient au moins 30 ans
        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteAgeMin(30);
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        // Viewer a 25 ans → ne doit PAS voir Target
        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileVisibleWhenViewerAgeWithinVisibiliteRange(): void
    {
        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteAgeMin(20);
        $parametres->setVisibiliteAgeMax(30);
        $parametres->setVisibiliteDistanceMax(null); // Pas de restriction distance
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        // Viewer a 25 ans → dans la tranche [20, 30]
        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileHiddenWhenViewerTooOldForVisibiliteAgeMax(): void
    {
        // Créer un viewer plus âgé
        $olderViewer = $this->createTestUser($this->em, [
            'email'  => 'older@test.com',
            'prenom' => 'OlderViewer',
            'genre'  => 'HOMME',
            'age'    => 45,
        ]);

        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteAgeMax(35);
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($olderViewer);
        $data = $this->postFilter();

        $this->assertNotContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileVisibleWhenNoAgeRestriction(): void
    {
        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        // Pas de ParametresUtilisateur → pas de restriction d'âge
        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertContains($target->getId(), array_column($data, 'id'));
    }

    // ========================================================================
    //  6. VISIBILITÉ – Restriction par GENRE
    // ========================================================================

    public function testProfileHiddenWhenViewerGenreDoesNotMatchVisibiliteGenre(): void
    {
        // Target ne veut être vu que par des FEMME
        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteGenre('FEMME');
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        // Viewer est HOMME → ne doit PAS voir Target
        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileVisibleWhenViewerGenreMatchesVisibiliteGenre(): void
    {
        // Target ne veut être vu que par des HOMME
        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteGenre('HOMME');
        $parametres->setVisibiliteDistanceMax(null); // Pas de restriction distance
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        // Viewer est HOMME → doit voir Target
        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileVisibleWhenVisibiliteGenreIsNull(): void
    {
        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteGenre(null); // Pas de restriction genre
        $parametres->setVisibiliteDistanceMax(null); // Pas de restriction distance
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertContains($target->getId(), array_column($data, 'id'));
    }

    // ========================================================================
    //  7. VISIBILITÉ – Restriction par DISTANCE
    // ========================================================================

    public function testProfileHiddenWhenViewerTooFarForVisibiliteDistance(): void
    {
        $this->setLocation($this->viewer, 48.8566, 2.3522); // Paris

        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $this->setLocation($target, 45.764, 4.836); // Lyon (~390 km)

        // Target limite sa visibilité à 50 km
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteDistanceMax(50);
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileVisibleWhenViewerWithinVisibiliteDistance(): void
    {
        $this->setLocation($this->viewer, 48.8566, 2.3522); // Paris

        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $this->setLocation($target, 48.900, 2.350); // ~5 km

        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteDistanceMax(50);
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileVisibleWhenVisibiliteDistanceIsNull(): void
    {
        $this->setLocation($this->viewer, 48.8566, 2.3522);

        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $this->setLocation($target, 45.764, 4.836); // Lyon (loin)

        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteDistanceMax(null); // Pas de restriction
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertContains($target->getId(), array_column($data, 'id'));
    }

    // ========================================================================
    //  8. EXCLUSIONS – Propre profil / Déjà liké / Modérateur
    // ========================================================================

    public function testOwnProfileIsNeverDisplayed(): void
    {
        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($this->viewer->getId(), array_column($data, 'id'));
    }

    public function testAlreadyLikedProfileIsExcluded(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $like = new Like($this->viewer, $bob);
        $this->em->persist($like);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($bob->getId(), array_column($data, 'id'));
    }

    public function testAlreadyPassedProfileIsExcluded(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $pass = new Like($this->viewer, $bob);
        $pass->setType('PASS');
        $this->em->persist($pass);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($bob->getId(), array_column($data, 'id'));
    }

    public function testModeratorProfileIsExcluded(): void
    {
        $mod = $this->createTestUser($this->em, [
            'email'      => 'mod@test.com',
            'prenom'     => 'Moderator',
            'genre'      => 'HOMME',
            'age'        => 28,
            'roleMetier' => Utilisateur::ROLE_MODERATEUR,
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($mod->getId(), array_column($data, 'id'));
    }

    // ========================================================================
    //  9. PHOTOS – Affichage conditionnel dans le HTML
    // ========================================================================

    public function testDiscoverPageShowsPhotoProfil(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $bob->setPhotoProfil('bob-main.jpg');
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $this->assertStringContainsString('bob-main.jpg', $this->client->getResponse()->getContent());
    }

    public function testDiscoverPageShowsGalleryPhotosWhenNoPhotoProfil(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $bob->setPhotoProfil(null);
        $bob->setPhotos(['gallery1.jpg', 'gallery2.jpg']);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('gallery1.jpg', $content);
        $this->assertStringContainsString('gallery2.jpg', $content);
    }

    public function testInvisibleProfilePhotosAreNotShown(): void
    {
        $ghost = $this->createTestUser($this->em, [
            'email'            => 'ghost@test.com',
            'prenom'           => 'GhostPhoto',
            'genre'            => 'HOMME',
            'age'              => 30,
            'statutVisibilite' => false,
        ]);
        $ghost->setPhotoProfil('ghost-secret.jpg');
        $ghost->setPhotos(['ghost-gallery.jpg']);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $this->client->request('GET', '/discover');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringNotContainsString('ghost-secret.jpg', $content);
        $this->assertStringNotContainsString('ghost-gallery.jpg', $content);
    }

    public function testInvisibleProfilePhotosNotInFilterResponse(): void
    {
        $ghost = $this->createTestUser($this->em, [
            'email'            => 'ghost@test.com',
            'prenom'           => 'Ghost',
            'genre'            => 'HOMME',
            'age'              => 30,
            'statutVisibilite' => false,
        ]);
        $ghost->setPhotos(['secret1.jpg', 'secret2.jpg']);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        // Le profil invisible ne doit PAS être dans les résultats du tout
        $this->assertNotContains($ghost->getId(), array_column($data, 'id'));
    }

    // ========================================================================
    //  10. VISIBILITÉ COMBINÉE
    // ========================================================================

    public function testProfileHiddenByAgeAndGenreCombinedRestriction(): void
    {
        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteAgeMin(30);     // Viewer a 25 → trop jeune
        $parametres->setVisibiliteGenre('FEMME');  // Viewer est HOMME → mauvais genre
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertNotContains($target->getId(), array_column($data, 'id'));
    }

    public function testProfileVisibleWhenAllVisibilityConditionsMet(): void
    {
        $this->setLocation($this->viewer, 48.8566, 2.3522);

        $target = $this->createTestUser($this->em, [
            'email'  => 'target@test.com',
            'prenom' => 'Target',
            'genre'  => 'FEMME',
            'age'    => 28,
        ]);
        $this->setLocation($target, 48.860, 2.355); // très proche

        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteAgeMin(20);
        $parametres->setVisibiliteAgeMax(30);
        $parametres->setVisibiliteGenre('HOMME');
        $parametres->setVisibiliteDistanceMax(50);
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $target->getId());
        $this->assertNotNull($profile, 'Target doit être visible quand toutes les conditions sont satisfaites');

        // Vérifier que les détails sont complets
        $this->assertSame('Target', $profile['prenom']);
        $this->assertSame(28, $profile['age']);
        $this->assertSame('FEMME', $profile['genre']);
    }

    public function testProfileWithPhotosAndVisibilityShowsAllDetails(): void
    {
        $this->setLocation($this->viewer, 48.8566, 2.3522);

        $target = $this->createTestUser($this->em, [
            'email'       => 'target@test.com',
            'prenom'      => 'Target',
            'genre'       => 'FEMME',
            'age'         => 28,
            'ville'       => 'Paris',
            'description' => 'Salut tout le monde',
        ]);
        $this->setLocation($target, 48.860, 2.355);
        $target->setPhotos(['photo_a.jpg', 'photo_b.jpg']);
        $target->setPhotoProfil('profil_main.jpg');

        $sport = $this->makeCentre('Randonnée');
        $this->attachCentre($target, $sport);

        $parametres = new ParametresUtilisateur($target);
        $parametres->setVisibiliteGenre('HOMME');
        $parametres->setVisibiliteDistanceMax(100);
        $target->setParametres($parametres);
        $this->em->persist($parametres);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $target->getId());
        $this->assertNotNull($profile);

        // Informations personnelles
        $this->assertSame('Target', $profile['prenom']);
        $this->assertSame(28, $profile['age']);
        $this->assertSame('FEMME', $profile['genre']);
        $this->assertSame('Paris', $profile['ville']);
        $this->assertSame('Salut tout le monde', $profile['description']);

        // Photos
        $this->assertContains('photo_a.jpg', $profile['photos']);
        $this->assertContains('photo_b.jpg', $profile['photos']);

        // Distance
        $this->assertIsNumeric($profile['distance']);

        // Centres d'intérêt
        $this->assertContains('Randonnée', $profile['centresInteret']);
    }

    // ========================================================================
    //  11. CAS LIMITES
    // ========================================================================

    public function testFilterWithNoOtherUsersReturnsEmptyArray(): void
    {
        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertIsArray($data);
        $this->assertEmpty($data);
    }

    public function testMultipleProfilesAreAllReturnedWithDetails(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $alice = $this->createTestUser($this->em, [
            'email' => 'alice@test.com', 'prenom' => 'Alice', 'genre' => 'FEMME', 'age' => 26,
        ]);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $ids = array_column($data, 'id');
        $this->assertContains($bob->getId(), $ids);
        $this->assertContains($alice->getId(), $ids);
        $this->assertCount(2, $data);
    }

    public function testEachProfileHasUniqueId(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->createTestUser($this->em, [
                'email'  => "user{$i}@test.com",
                'prenom' => "User{$i}",
                'genre'  => 'HOMME',
                'age'    => 20 + $i,
            ]);
        }

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $ids = array_column($data, 'id');
        $this->assertSame(count($ids), count(array_unique($ids)));
    }

    public function testFilterResponseIsLimitedTo20Profiles(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->createTestUser($this->em, [
                'email'  => "bulk{$i}@test.com",
                'prenom' => "Bulk{$i}",
                'genre'  => 'HOMME',
                'age'    => 20 + ($i % 10),
            ]);
        }

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $this->assertLessThanOrEqual(20, count($data));
    }

    public function testProfileDetailWithManyPhotos(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $bob->setPhotos(['p1.jpg', 'p2.jpg', 'p3.jpg', 'p4.jpg', 'p5.jpg']);
        $this->em->flush();

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertCount(5, $profile['photos']);
    }

    public function testProfileDetailWithManyCentresInteret(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);
        $c1 = $this->makeCentre('Cuisine');
        $c2 = $this->makeCentre('Lecture');
        $c3 = $this->makeCentre('Voyage');
        $this->attachCentre($bob, $c1);
        $this->attachCentre($bob, $c2);
        $this->attachCentre($bob, $c3);

        $this->client->loginUser($this->viewer);
        $data = $this->postFilter();

        $profile = $this->findProfileInResults($data, $bob->getId());
        $this->assertNotNull($profile);
        $this->assertCount(3, $profile['centresInteret']);
        $this->assertContains('Cuisine', $profile['centresInteret']);
        $this->assertContains('Lecture', $profile['centresInteret']);
        $this->assertContains('Voyage', $profile['centresInteret']);
    }

    public function testDiscoverPageActionButtonsExist(): void
    {
        $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $crawler = $this->client->request('GET', '/discover');

        // Boutons "Passer" et "Liker"
        $this->assertSelectorExists('button[data-action="pass"]');
        $this->assertSelectorExists('button[data-action="like"]');
    }

    public function testDiscoverPageProfileCardHasUserIdAttribute(): void
    {
        $bob = $this->createTestUser($this->em, [
            'email' => 'bob@test.com', 'prenom' => 'Bob', 'genre' => 'HOMME', 'age' => 28,
        ]);

        $this->client->loginUser($this->viewer);
        $crawler = $this->client->request('GET', '/discover');

        $card = $crawler->filter('.profile-card');
        $this->assertGreaterThan(0, $card->count());
        $this->assertSame((string)$bob->getId(), $card->first()->attr('data-user-id'));
    }
}

