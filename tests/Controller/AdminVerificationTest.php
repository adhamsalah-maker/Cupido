<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\DocumentIdentite;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels pour la modération des inscriptions.
 * Couvre l'accès au dashboard admin, la file de vérification et les décisions approve/reject.
 */
final class AdminVerificationTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $projectDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();

        $this->em = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();

        // Mets à jour le schéma (crée les tables manquantes)
        $schemaTool->updateSchema($metadata);

        // Nettoyage complet des données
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

        $this->projectDir = $this->client->getContainer()->getParameter('kernel.project_dir');
    }



    private function createPendingDocument(Utilisateur $user, string $filename = 'doc_test.txt'): DocumentIdentite
    {
        // On crée un fichier physique car le controller vérifie son existence
        $dir = $this->projectDir . '/var/uploads/identity_documents';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        file_put_contents($dir . '/' . $filename, 'fixture');

        $doc = new DocumentIdentite($user, 'CNI', $filename);
        $this->em->persist($doc);
        $this->em->flush();

        return $doc;
    }

    private static function getPrivate(object $obj, string $prop): mixed
    {
        $rp = new \ReflectionProperty($obj, $prop);
        return $rp->getValue($obj);
    }

    /**
     * Vérifie que seuls les modérateurs peuvent accéder au dashboard admin.
     * Un visiteur non connecté doit être redirigé, un user normal reçoit un 403.
     */
    public function testAdminDashboardRequiresModeratorRole(): void
    {
        // Non connecté => redirection vers login admin
        $this->client->request('GET', '/admin/dashboard');
        $this->assertTrue($this->client->getResponse()->isRedirect());
        $this->assertStringContainsString('/admin', $this->client->getResponse()->headers->get('Location') ?? '');

        // User classique => accès refusé
        $user = $this->createTestUser($this->em, ['email' => 'user@example.com', 'prenom' => 'USER', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR]);
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/dashboard');
        $this->assertResponseStatusCodeSame(403);

        // Modérateur => OK
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $this->client->loginUser($mod);
        $this->client->request('GET', '/admin/dashboard');
        $this->assertResponseIsSuccessful();
    }

    /**
     * Vérifie que la liste et le détail de vérification fonctionnent pour les docs en attente.
     * Une fois un document traité, son détail n'est plus accessible.
     */
    public function testVerificationQueueAndDetailRequirePendingStatus(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $user = $this->createTestUser($this->em, ['email' => 'pending@example.com', 'prenom' => 'PENDING', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR, 'statutCompte' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION]);
        $doc = $this->createPendingDocument($user);

        $this->client->loginUser($mod);

        // La liste de vérification est accessible
        $this->client->request('GET', '/admin/verification');
        $this->assertResponseIsSuccessful();

        // Le détail d'un doc en attente est accessible
        $this->client->request('GET', '/admin/verification/' . $doc->getId());
        $this->assertResponseIsSuccessful();

        // On refuse le document
        $this->client->request('POST', '/admin/verification/' . $doc->getId() . '/decide', [
            'decision' => 'reject',
            'reason'   => 'Document expiré',
            'comment'  => 'Test',
        ]);
        $this->assertResponseRedirects('/admin/verification');

        // Maintenant que le doc est traité, son détail redirige
        $this->client->request('GET', '/admin/verification/' . $doc->getId());
        $this->assertResponseRedirects('/admin/verification');
    }

    /**
     * Vérifie qu'approuver un document passe son statut à VALIDE
     * et active le compte utilisateur associé.
     */
    public function testApproveUpdatesDocumentAndActivatesUser(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $user = $this->createTestUser($this->em, ['email' => 'pending@example.com', 'prenom' => 'PENDING', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR, 'statutCompte' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION]);
        $doc = $this->createPendingDocument($user, 'approve.txt');

        $this->client->loginUser($mod);

        $this->client->request('POST', '/admin/verification/' . $doc->getId() . '/decide', [
            'decision' => 'approve',
            'reason'   => '',
            'comment'  => 'OK',
        ]);

        $this->assertResponseRedirects('/admin/verification');

        $this->em->refresh($doc);
        $this->em->refresh($user);

        // Le document passe en VALIDE et l'utilisateur devient ACTIF
        $this->assertSame(DocumentIdentite::STATUT_VALIDE, $doc->getStatutVerification());
        $this->assertSame(Utilisateur::STATUT_ACTIF, $user->getStatutCompte());

        // Les infos du modérateur et la date sont enregistrées
        $this->assertInstanceOf(Utilisateur::class, self::getPrivate($doc, 'moderateur'));
        $this->assertNotNull(self::getPrivate($doc, 'dateVerification'));
        $this->assertSame('OK', self::getPrivate($doc, 'commentaireModerateur'));
    }

    /**
     * Vérifie qu'un refus marque le document comme REFUSE sans activer le compte.
     * Le commentaire final combine la raison et le commentaire libre.
     */
    public function testRejectUpdatesDocumentKeepsUserStatusAndStoresCombinedComment(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $user = $this->createTestUser($this->em, ['email' => 'pending@example.com', 'prenom' => 'PENDING', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR, 'statutCompte' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION]);
        $doc = $this->createPendingDocument($user, 'reject.txt');

        $this->client->loginUser($mod);

        $this->client->request('POST', '/admin/verification/' . $doc->getId() . '/decide', [
            'decision' => 'reject',
            'reason'   => 'Document illisible ou de mauvaise qualité',
            'comment'  => 'Veuillez renvoyer une photo plus nette',
        ]);

        $this->assertResponseRedirects('/admin/verification');

        $this->em->refresh($doc);
        $this->em->refresh($user);

        $this->assertSame(DocumentIdentite::STATUT_REFUSE, $doc->getStatutVerification());

        // La raison et le commentaire sont concaténés
        $this->assertSame(
            'Document illisible ou de mauvaise qualité - Veuillez renvoyer une photo plus nette',
            self::getPrivate($doc, 'commentaireModerateur')
        );

        // Le compte reste en attente de validation
        $this->assertSame(Utilisateur::STATUT_EN_ATTENTE_VALIDATION, $user->getStatutCompte());
    }

    /**
     * Vérifie qu'une décision invalide (ni approve ni reject) renvoie vers le détail du document.
     */
    public function testInvalidDecisionRedirectsBackToDetail(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $user = $this->createTestUser($this->em, ['email' => 'pending@example.com', 'prenom' => 'PENDING', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR, 'statutCompte' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION]);
        $doc = $this->createPendingDocument($user, 'invalid.txt');

        $this->client->loginUser($mod);

        $this->client->request('POST', '/admin/verification/' . $doc->getId() . '/decide', [
            'decision' => 'request_new_doc',
        ]);

        // Décision non reconnue => retour au détail
        $this->assertResponseRedirects('/admin/verification/' . $doc->getId());
    }

    /**
     * Vérifie que le fichier du document est accessible aux modérateurs mais pas aux users normaux.
     */
    public function testDocumentFileIsServedToModeratorAndForbiddenToNormalUser(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $user = $this->createTestUser($this->em, ['email' => 'pending@example.com', 'prenom' => 'PENDING', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR, 'statutCompte' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION]);
        $doc = $this->createPendingDocument($user, 'file.txt');

        // Un user normal ne peut pas voir les fichiers admin
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/document/' . $doc->getId() . '/file');
        $this->assertResponseStatusCodeSame(403);

        // Le modérateur peut consulter le fichier
        $this->client->loginUser($mod);
        $this->client->request('GET', '/admin/document/' . $doc->getId() . '/file');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('inline', $this->client->getResponse()->headers->get('Content-Disposition') ?? '');
        $this->assertSame('fixture', $this->client->getResponse()->getContent());
    }

    /**
     * Vérifie qu'accéder à un document inexistant retourne une 404.
     */
    public function testDocumentFileNotFoundReturns404(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $this->client->loginUser($mod);

        // Document inexistant
        $this->client->request('GET', '/admin/document/99999/file');
        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * Vérifie qu'essayer de décider sur un document déjà traité redirige avec une erreur.
     */
    public function testDecideOnAlreadyProcessedDocumentRedirects(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $user = $this->createTestUser($this->em, ['email' => 'pending@example.com', 'prenom' => 'PENDING', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR, 'statutCompte' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION]);
        $doc = $this->createPendingDocument($user, 'processed.txt');

        $this->client->loginUser($mod);

        // On approuve d'abord
        $this->client->request('POST', '/admin/verification/' . $doc->getId() . '/decide', [
            'decision' => 'approve',
            'reason'   => '',
            'comment'  => 'OK',
        ]);
        $this->assertResponseRedirects('/admin/verification');

        // On essaye de décider à nouveau
        $this->client->request('POST', '/admin/verification/' . $doc->getId() . '/decide', [
            'decision' => 'reject',
            'reason'   => 'Test',
            'comment'  => '',
        ]);
        $this->assertResponseRedirects('/admin/verification');
    }

    /**
     * Vérifie que la page de login admin redirige vers le dashboard si déjà modérateur.
     */
    public function testAdminLoginRedirectsIfAlreadyModerator(): void
    {
        $mod = $this->createTestUser($this->em, ['email' => 'mod@example.com', 'prenom' => 'MOD', 'roleMetier' => Utilisateur::ROLE_MODERATEUR]);
        $this->client->loginUser($mod);

        $this->client->request('GET', '/admin');
        $this->assertResponseRedirects('/admin/dashboard');
    }

    /**
     * Vérifie que la page de login admin redirige vers l'accueil si user normal connecté.
     */
    public function testAdminLoginRedirectsNormalUserToHome(): void
    {
        $user = $this->createTestUser($this->em, ['email' => 'user@example.com', 'prenom' => 'USER', 'roleMetier' => Utilisateur::ROLE_UTILISATEUR]);
        $this->client->loginUser($user);

        $this->client->request('GET', '/admin');
        $this->assertResponseRedirects('/');
    }
}
