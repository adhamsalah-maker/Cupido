<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Like;
use App\Entity\Notification;
use App\Entity\Utilisateur;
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
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $_ENV['MAILER_DSN'] = $_ENV['MAILER_DSN'] ?? 'null://null';
        $_SERVER['MAILER_DSN'] = $_ENV['MAILER_DSN'];
        putenv('MAILER_DSN=' . $_ENV['MAILER_DSN']);

        $this->client = static::createClient();

        $this->em = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    private function createUser(
        string $email,
        string $pseudo,
        int $age,
        ?string $genre,
        bool $visible = true,
        string $roleMetier = Utilisateur::ROLE_UTILISATEUR,
        string $statut = Utilisateur::STATUT_ACTIF
    ): Utilisateur {
        $u = new Utilisateur();
        $u->setEmail($email);
        $u->setPseudo($pseudo);
        $u->setMotDePasse('hashed');
        $u->setAge($age);
        $u->setGenre($genre);
        $u->setStatutVisibilite($visible);
        $u->setRoleMetier($roleMetier);
        $u->setStatutCompte($statut);

        $this->em->persist($u);
        $this->em->flush();
        return $u;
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
        $u1 = $this->createUser('u1@example.com', 'U1', 25, 'HOMME', true);
        $this->client->loginUser($u1);

        $this->client->request('GET', '/discover');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucun profil à proximité');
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
        $u1 = $this->createUser('u1@example.com', 'U1', 25, 'HOMME', true);

        // Profils candidats
        $included = $this->createUser('f1@example.com', 'F_IN', 24, 'FEMME', true);        // OK
        $ageOut   = $this->createUser('f2@example.com', 'F_AGE_OUT', 40, 'FEMME', true);   // Trop vieille
        $wrongG   = $this->createUser('m2@example.com', 'M_WRONG', 26, 'HOMME', true);     // Même genre
        $hidden   = $this->createUser('f3@example.com', 'F_HIDDEN', 26, 'FEMME', false);   // Profil masqué
        $moder    = $this->createUser('mod@example.com', 'MOD', 26, 'FEMME', true, Utilisateur::ROLE_MODERATEUR);

        // Déjà likée => exclue
        $liked = $this->createUser('f4@example.com', 'F_LIKED', 26, 'FEMME', true);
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
        $u1 = $this->createUser('u1@example.com', 'U1', 25, 'HOMME', true);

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
}
