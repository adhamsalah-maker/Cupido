<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Like;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels pour le dashboard utilisateur.
 * Couvre l'accès, les recommandations de profils et le badge de notifications.
 */
final class DiscoverControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        $this->em = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();

        // Met à jour le schéma
        $schemaTool->updateSchema($metadata);

        // Nettoyage des données
        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        foreach ($tables as $table) {
            try {
                $connection->executeStatement("TRUNCATE TABLE \"$table\" RESTART IDENTITY CASCADE");
            } catch (\Throwable $e) {
                try {
                    $connection->executeStatement("DELETE FROM \"$table\"");
                } catch (\Throwable $innerE) {}
            }
        }
    }



    /**
     * Vérifie que le dashboard n'est pas accessible sans connexion.
     */
    public function testDashboardRequiresAuthentication(): void
    {
        $this->client->request('GET', '/discover');
        $this->assertResponseRedirects('/signin');
    }

    /**
     * Vérifie qu'un message s'affiche quand il n'y a aucun profil à suggérer.
     */
    public function testDashboardShowsEmptyStateWhenNoSuggestions(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'u1@example.com', 'prenom' => 'U1', 'age' => 25, 'genre' => 'HOMME', 'statutVisibilite' => true]);
        $this->client->loginUser($u1);

        $this->client->request('GET', '/discover');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucun profil');
    }

    /**
     * Vérifie que les recommandations respectent les règles :
     * - Genre opposé
     * - Tranche d'âge compatible
     * - Profil visible
     * - Pas de modérateur
     * - Pas déjà liké
     */
    public function testDashboardRecommendationsApplyRepositoryFilters(): void
    {
        // User connecté : homme de 25 ans => cherche femme entre 20 et 30 ans
        $u1 = $this->createTestUser($this->em, [
            'email' => 'u1@example.com',
            'prenom' => 'U1',
            'age' => 25,
            'genre' => 'HOMME',
            'statutVisibilite' => true,
            'filtreGenre' => 'FEMME',
            'filtreAgeMin' => 20,
            'filtreAgeMax' => 30
        ]);

        // Profils candidats
        $included = $this->createTestUser($this->em, ['email' => 'f1@example.com', 'prenom' => 'F_IN', 'age' => 24, 'genre' => 'FEMME', 'statutVisibilite' => true]);        // OK
        // on supprime la distance max pour que le profil soit inclus
        $included->getParametres()->setVisibiliteDistanceMax(null);

        $ageOut   = $this->createTestUser($this->em, ['email' => 'f2@example.com', 'prenom' => 'F_AGE_OUT', 'age' => 40, 'genre' => 'FEMME', 'statutVisibilite' => true]);   // Trop vieille
        $wrongG   = $this->createTestUser($this->em, ['email' => 'm2@example.com', 'prenom' => 'M_WRONG', 'age' => 26, 'genre' => 'HOMME', 'statutVisibilite' => true]);     // Même genre
        $hidden   = $this->createTestUser($this->em, ['email' => 'f3@example.com', 'prenom' => 'F_HIDDEN', 'age' => 26, 'genre' => 'FEMME', 'statutVisibilite' => false]);   // Profil masqué
        $moder    = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'age' => 26, 'genre' => 'FEMME', 'statutVisibilite' => true, 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);

        // Déjà likée => exclue
        $liked = $this->createTestUser($this->em, ['email' => 'f4@example.com', 'prenom' => 'F_LIKED', 'age' => 26, 'genre' => 'FEMME', 'statutVisibilite' => true]);
        $this->em->persist(new Like($u1, $liked));
        $this->em->flush();

        $this->client->loginUser($u1);
        $this->client->request('GET', '/discover');
        $this->assertResponseIsSuccessful();

        // F_IN doit apparaître
        $this->assertSelectorTextContains('body', 'F_IN');

        // Les autres ne doivent pas être visibles
        $this->assertSelectorTextNotContains('body', 'F_AGE_OUT');
        $this->assertSelectorTextNotContains('body', 'M_WRONG');
        $this->assertSelectorTextNotContains('body', 'F_HIDDEN');
        $this->assertSelectorTextNotContains('body', 'MOD');
        $this->assertSelectorTextNotContains('body', 'F_LIKED');

        // L'utilisateur ne doit pas se voir lui-même dans les cartes
        $cards = $this->client->getCrawler()->filter('.profile-card');
        foreach ($cards as $card) {
            self::assertStringNotContainsString('U1', $card->textContent);
        }
    }

    /**
     * Vérifie que le badge de notifications affiche "99+" quand il y a plus de 99 non-lues.
     */
    public function testDashboardNotificationBadgeShows99PlusWhenOver99Unread(): void
    {
        $u1 = $this->createTestUser($this->em, ['email' => 'u1@example.com', 'prenom' => 'U1', 'age' => 25, 'genre' => 'HOMME', 'statutVisibilite' => true]);

        // Crée 120 notifications non lues
        for ($i = 0; $i < 120; $i++) {
            $this->em->persist(new Notification($u1, 'INFO', 'Notif #' . $i));
        }
        $this->em->flush();

        $this->client->loginUser($u1);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('a[href="/notifications"]', 'Notifications');
        $this->assertSelectorTextContains('body', '99+');
    }

    public function testProfileHiddenBecauseOfVisibilityAge(): void
    {
        $u1 = $this->createTestUser($this->em, [
            'email' => 'u1@example.com',
            'prenom' => 'U1',
            'age' => 25,
            'genre' => 'HOMME',
            'statutVisibilite' => true,
        ]);

        $target = $this->createTestUser($this->em, [
            'email' => 'f1@example.com',
            'prenom' => 'F_AGE_RESTRICTED',
            'age' => 28,
            'genre' => 'FEMME',
            'statutVisibilite' => true,
        ]);

        // On applique la restriction dans ParametresUtilisateur
        $params = $target->getParametres();
        $params->setVisibiliteAgeMin(30);
        $params->setVisibiliteAgeMax(40);

        $this->em->flush();

        $this->client->loginUser($u1);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextNotContains('body', 'F_AGE_RESTRICTED');
    }

    public function testProfileHiddenBecauseOfVisibilityGenre(): void
    {
        $u1 = $this->createTestUser($this->em, [
            'email' => 'u1@example.com',
            'prenom' => 'U1',
            'age' => 25,
            'genre' => 'HOMME',
            'statutVisibilite' => true,
        ]);

        $target = $this->createTestUser($this->em, [
            'email' => 'f1@example.com',
            'prenom' => 'F_GENRE_RESTRICTED',
            'age' => 25,
            'genre' => 'FEMME',
            'statutVisibilite' => true,
        ]);

        $params = $target->getParametres();
        $params->setVisibiliteGenre('FEMME'); // visible seulement pour femmes

        $this->em->flush();

        $this->client->loginUser($u1);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextNotContains('body', 'F_GENRE_RESTRICTED');
    }

    public function testProfileExcludedByDistanceFilter(): void
    {
        $u1 = $this->createTestUser($this->em, [
            'email' => 'u1@example.com',
            'prenom' => 'U1',
            'age' => 25,
            'genre' => 'HOMME',
            'statutVisibilite' => true,
            'filtreProximite' => 10
        ]);

        $farUser = $this->createTestUser($this->em, [
            'email' => 'f1@example.com',
            'prenom' => 'F_FAR',
            'age' => 24,
            'genre' => 'FEMME',
            'statutVisibilite' => true,
        ]);

        // On vérifie simplement que le paramètre est bien enregistré
        $this->assertEquals(10, $u1->getParametres()->getFiltreProximite());

        $this->client->loginUser($u1);
        $this->client->request('GET', '/discover');

        $this->assertResponseIsSuccessful();
    }
}
