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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tests fonctionnels pour la gestion des utilisateurs côté modération.
 * Couvre la liste, le filtre par statut et les actions de changement de statut.
 */
final class AdminUsersTest extends WebTestCase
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
        $this->projectDir = $this->client->getContainer()->getParameter('kernel.project_dir');

        if ($this->client->getContainer()->has('mailer.message_logger_listener')) {
            $this->client->getContainer()->get('mailer.message_logger_listener')->reset();
        }

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->updateSchema($metadata);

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
    }

    private function createModerator(string $email = 'modo-users@test.com', string $prenom = 'ModoUsers'): Utilisateur
    {
        return $this->createTestUser($this->em, [
            'email' => $email,
            'prenom' => $prenom,
            'roleMetier' => Utilisateur::ROLE_MODERATEUR,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
    }

    private function createRegularUser(
        string $email,
        string $prenom,
        string $statut = Utilisateur::STATUT_ACTIF,
        ?string $ville = null
    ): Utilisateur {
        return $this->createTestUser($this->em, [
            'email' => $email,
            'prenom' => $prenom,
            'roleMetier' => Utilisateur::ROLE_UTILISATEUR,
            'statutCompte' => $statut,
            'ville' => $ville,
        ]);
    }

    private function createPendingDocument(Utilisateur $user, string $filename): DocumentIdentite
    {
        $dir = $this->projectDir . '/var/uploads/identity_documents';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }

        file_put_contents($dir . '/' . $filename, 'fixture');

        $document = new DocumentIdentite($user, 'CNI', $filename);
        $this->em->persist($document);
        $this->em->flush();

        return $document;
    }

    private function getUserRoutePath(string $routeName, Utilisateur $utilisateur): string
    {
        return static::getContainer()->get(UrlGeneratorInterface::class)->generate($routeName, [
            'id' => $utilisateur->getId(),
        ]);
    }

    private function getActionCsrfTokenFromList(string $statut, string $routeName, Utilisateur $utilisateur): string
    {
        $crawler = $this->client->request('GET', '/admin/utilisateurs?statut=' . urlencode($statut));
        $this->assertResponseIsSuccessful();

        $form = $crawler->filter(sprintf('form[action="%s"]', $this->getUserRoutePath($routeName, $utilisateur)));
        $this->assertCount(1, $form, 'Le formulaire attendu doit être visible dans la liste filtrée.');

        return (string) $form->filter('input[name="_token"]')->attr('value');
    }

    private function generateCsrfTokenForCurrentClient(string $tokenId, string $seedStatut = Utilisateur::STATUT_ACTIF): string
    {
        $this->client->request('GET', '/admin/utilisateurs?statut=' . urlencode($seedStatut));
        $this->assertResponseIsSuccessful();

        $request = $this->client->getRequest();
        $this->assertInstanceOf(Request::class, $request);

        $requestStack = static::getContainer()->get(RequestStack::class);
        $requestStack->push($request);

        try {
            $token = static::getContainer()->get('security.csrf.token_manager')->getToken($tokenId)->getValue();

            if ($request->hasSession()) {
                $request->getSession()->save();
            }

            return $token;
        } finally {
            $requestStack->pop();
        }
    }

    public function testUsersListRequiresModeratorRole(): void
    {
        $this->client->request('GET', '/admin/utilisateurs');
        $this->assertTrue($this->client->getResponse()->isRedirect());
        $this->assertStringContainsString('/admin', $this->client->getResponse()->headers->get('Location') ?? '');

        $user = $this->createRegularUser('simple-user@test.com', 'SimpleUser');
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/utilisateurs');
        $this->assertResponseStatusCodeSame(403);

        $moderator = $this->createModerator();
        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs');
        $this->assertResponseIsSuccessful();
    }

    public function testUsersListWithoutFilterShowsAllUsersAndNoActionsColumn(): void
    {
        $moderator = $this->createModerator();
        $this->createRegularUser('actif-list@test.com', 'ActifList', Utilisateur::STATUT_ACTIF, 'Paris');
        $this->createRegularUser('blocked-list@test.com', 'BlockedList', Utilisateur::STATUT_BLOQUE, 'Lyon');
        $this->createRegularUser('pending-list@test.com', 'PendingList', Utilisateur::STATUT_EN_ATTENTE_VALIDATION, 'Lille');
        $this->createRegularUser('deleted-list@test.com', 'DeletedList', Utilisateur::STATUT_SUPPRIME, 'Marseille');

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Liste des utilisateurs');
        $this->assertSelectorTextContains('body', 'ActifList');
        $this->assertSelectorTextContains('body', 'BlockedList');
        $this->assertSelectorTextContains('body', 'PendingList');
        $this->assertSelectorTextContains('body', 'DeletedList');
        $this->assertSelectorTextContains('body', 'Paris');
        $this->assertSelectorTextContains('body', Utilisateur::STATUT_ACTIF);
        $this->assertSelectorTextContains('body', Utilisateur::STATUT_BLOQUE);
        $this->assertSelectorTextContains('body', Utilisateur::STATUT_EN_ATTENTE_VALIDATION);
        $this->assertSelectorTextContains('body', Utilisateur::STATUT_SUPPRIME);

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Filtrer par statut', $content);
        $this->assertStringContainsString('EN_ATTENTE_DOC', $content);
        $this->assertStringContainsString('EN_ATTENTE_VALIDATION', $content);
        $this->assertStringContainsString('ACTIF', $content);
        $this->assertStringContainsString('BLOQUE', $content);
        $this->assertStringContainsString('SUPPRIME', $content);
        $this->assertStringNotContainsString('>Actions<', $content);
    }

    public function testUsersListShowsEmptyStateWhenFilterMatchesNobody(): void
    {
        $moderator = $this->createModerator();

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs?statut=' . Utilisateur::STATUT_SUPPRIME);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucun utilisateur trouvé.');
    }

    public function testUsersListFilterActifShowsOnlyActiveUsersAndBlockAction(): void
    {
        $moderator = $this->createModerator();
        $activeUser = $this->createRegularUser('actif-filter@test.com', 'ActifFilter', Utilisateur::STATUT_ACTIF);
        $otherModerator = $this->createModerator('actif-modo-filter@test.com', 'ModoFilter');
        $this->createRegularUser('blocked-filter@test.com', 'BlockedFilter', Utilisateur::STATUT_BLOQUE);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs?statut=' . Utilisateur::STATUT_ACTIF);

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('ActifFilter', $content);
        $this->assertStringContainsString('ModoFilter', $content);
        $this->assertStringNotContainsString('BlockedFilter', $content);
        $this->assertStringContainsString('>Actions<', $content);
        $this->assertStringContainsString('Bloquer', $content);
        $this->assertStringContainsString('Aucune action', $content);
        $this->assertStringContainsString($this->getUserRoutePath('admin_utilisateur_desactiver', $activeUser), $content);
        $this->assertStringNotContainsString($this->getUserRoutePath('admin_utilisateur_desactiver', $otherModerator), $content);
    }

    public function testUsersListFilterBlockedShowsOnlyBlockedUsersAndUnblockAction(): void
    {
        $moderator = $this->createModerator();
        $blockedUser = $this->createRegularUser('blocked-only@test.com', 'BlockedOnly', Utilisateur::STATUT_BLOQUE);
        $this->createRegularUser('active-only@test.com', 'ActiveOnly', Utilisateur::STATUT_ACTIF);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs?statut=' . Utilisateur::STATUT_BLOQUE);

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('BlockedOnly', $content);
        $this->assertStringNotContainsString('ActiveOnly', $content);
        $this->assertStringContainsString('Débloquer', $content);
        $this->assertStringContainsString($this->getUserRoutePath('admin_utilisateur_debloquer', $blockedUser), $content);
    }

    public function testUsersListFilterPendingValidationShowsValidationActions(): void
    {
        $moderator = $this->createModerator();
        $pendingUser = $this->createRegularUser(
            'pending-validation@test.com',
            'PendingValidation',
            Utilisateur::STATUT_EN_ATTENTE_VALIDATION
        );
        $this->createRegularUser('active-validation@test.com', 'ActiveValidation', Utilisateur::STATUT_ACTIF);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_VALIDATION);

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('PendingValidation', $content);
        $this->assertStringNotContainsString('ActiveValidation', $content);
        $this->assertStringContainsString('Valider', $content);
        $this->assertStringContainsString('Rejeter', $content);
        $this->assertStringContainsString($this->getUserRoutePath('admin_utilisateur_valider', $pendingUser), $content);
        $this->assertStringContainsString($this->getUserRoutePath('admin_utilisateur_rejeter', $pendingUser), $content);
    }

    public function testUsersListFilterPendingDocShowsDocumentActions(): void
    {
        $moderator = $this->createModerator();
        $pendingDocUser = $this->createRegularUser(
            'pending-doc@test.com',
            'PendingDoc',
            Utilisateur::STATUT_EN_ATTENTE_DOC
        );
        $this->createRegularUser('other-doc@test.com', 'OtherDoc', Utilisateur::STATUT_ACTIF);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_DOC);

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('PendingDoc', $content);
        $this->assertStringNotContainsString('OtherDoc', $content);
        $this->assertStringContainsString('Valider doc', $content);
        $this->assertStringContainsString('Rejeter doc', $content);
        $this->assertStringContainsString($this->getUserRoutePath('admin_utilisateur_valider_doc', $pendingDocUser), $content);
        $this->assertStringContainsString($this->getUserRoutePath('admin_utilisateur_rejeter_doc', $pendingDocUser), $content);
    }

    public function testUsersListFilterDeletedShowsRestoreAction(): void
    {
        $moderator = $this->createModerator();
        $deletedUser = $this->createRegularUser('deleted-filter@test.com', 'DeletedFilter', Utilisateur::STATUT_SUPPRIME);
        $this->createRegularUser('active-filter-2@test.com', 'ActiveFilter2', Utilisateur::STATUT_ACTIF);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs?statut=' . Utilisateur::STATUT_SUPPRIME);

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('DeletedFilter', $content);
        $this->assertStringNotContainsString('ActiveFilter2', $content);
        $this->assertStringContainsString('Remettre le compte', $content);
        $this->assertStringContainsString($this->getUserRoutePath('admin_utilisateur_remettre', $deletedUser), $content);
    }

    public function testAllUserStatusActionsReturn404WhenUserDoesNotExist(): void
    {
        $moderator = $this->createModerator();
        $this->client->loginUser($moderator);

        $uris = [
            '/admin/utilisateurs/999999/desactiver',
            '/admin/utilisateurs/999999/debloquer',
            '/admin/utilisateurs/999999/valider',
            '/admin/utilisateurs/999999/rejeter',
            '/admin/utilisateurs/999999/remettre',
            '/admin/utilisateurs/999999/valider-doc',
            '/admin/utilisateurs/999999/rejeter-doc',
        ];

        foreach ($uris as $uri) {
            $this->client->request('POST', $uri, ['_token' => 'any_token']);
            $this->assertResponseStatusCodeSame(404);
        }
    }

    public function testAllUserStatusActionsRejectInvalidCsrf(): void
    {
        $moderator = $this->createModerator();
        $user = $this->createRegularUser('csrf-user@test.com', 'CsrfUser', Utilisateur::STATUT_ACTIF);

        $this->client->loginUser($moderator);

        $uris = [
            '/admin/utilisateurs/' . $user->getId() . '/desactiver',
            '/admin/utilisateurs/' . $user->getId() . '/debloquer',
            '/admin/utilisateurs/' . $user->getId() . '/valider',
            '/admin/utilisateurs/' . $user->getId() . '/rejeter',
            '/admin/utilisateurs/' . $user->getId() . '/remettre',
            '/admin/utilisateurs/' . $user->getId() . '/valider-doc',
            '/admin/utilisateurs/' . $user->getId() . '/rejeter-doc',
        ];

        foreach ($uris as $uri) {
            $this->client->request('POST', $uri, ['_token' => 'token_invalide']);
            $this->assertResponseStatusCodeSame(403);
        }
    }

    public function testDesactiverUtilisateurBloqueCompteEnvoieMailEtForceLogout(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser('to-block@test.com', 'ToBlock', Utilisateur::STATUT_ACTIF);

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(Utilisateur::STATUT_ACTIF, 'admin_utilisateur_desactiver', $utilisateur);

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/desactiver', [
            '_token' => $csrfToken,
            'motif' => 'Comportement dangereux',
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_ACTIF);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $this->assertSame(Utilisateur::STATUT_BLOQUE, $userInDb->getStatutCompte());
        $this->assertNotNull($userInDb->getForceLogoutAt());

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        $this->assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', 'to-block@test.com');
        self::assertEmailSubjectContains($email, 'Votre compte a été suspendu');
        self::assertEmailHtmlBodyContains($email, 'Comportement dangereux');
        self::assertEmailHtmlBodyContains($email, 'contester cette suspension');
    }

    public function testDesactiverUtilisateurUtiliseMotifParDefautQuandMotifVide(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser('default-reason@test.com', 'DefaultReason', Utilisateur::STATUT_ACTIF);

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(Utilisateur::STATUT_ACTIF, 'admin_utilisateur_desactiver', $utilisateur);

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/desactiver', [
            '_token' => $csrfToken,
            'motif' => '   ',
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_ACTIF);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $this->assertSame(Utilisateur::STATUT_BLOQUE, $userInDb->getStatutCompte());

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        $this->assertNotNull($email);
        self::assertEmailHtmlBodyContains($email, 'Violation des conditions');
    }

    public function testAccountStatusRoutesRefuseToModifyModerator(): void
    {
        $moderator = $this->createModerator();
        $targetModerator = $this->createModerator('target-modo@test.com', 'TargetModo');

        $this->client->loginUser($moderator);

        $routes = [
            ['suffix' => 'desactiver', 'token' => 'desactiver_utilisateur_', 'redirect' => Utilisateur::STATUT_ACTIF],
            ['suffix' => 'debloquer', 'token' => 'debloquer_utilisateur_', 'redirect' => Utilisateur::STATUT_BLOQUE],
            ['suffix' => 'valider', 'token' => 'valider_utilisateur_', 'redirect' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION],
            ['suffix' => 'rejeter', 'token' => 'rejeter_utilisateur_', 'redirect' => Utilisateur::STATUT_EN_ATTENTE_VALIDATION],
            ['suffix' => 'remettre', 'token' => 'remettre_utilisateur_', 'redirect' => Utilisateur::STATUT_SUPPRIME],
        ];

        foreach ($routes as $route) {
            $csrfToken = $this->generateCsrfTokenForCurrentClient($route['token'] . $targetModerator->getId());

            $this->client->request('POST', '/admin/utilisateurs/' . $targetModerator->getId() . '/' . $route['suffix'], [
                '_token' => $csrfToken,
            ]);

            $this->assertResponseRedirects('/admin/utilisateurs?statut=' . $route['redirect']);

            $this->em->clear();
            $moderatorInDb = $this->em->getRepository(Utilisateur::class)->find($targetModerator->getId());
            $this->assertSame(Utilisateur::ROLE_MODERATEUR, $moderatorInDb->getRoleMetier());
            $this->assertSame(Utilisateur::STATUT_ACTIF, $moderatorInDb->getStatutCompte());
        }

        self::assertEmailCount(0);
    }

    public function testDebloquerUtilisateurReactiveCompteEnvoieMail(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser('to-unblock@test.com', 'ToUnblock', Utilisateur::STATUT_BLOQUE);
        $utilisateur->setForceLogoutAt(new \DateTimeImmutable('-1 hour'));
        $this->em->flush();

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(Utilisateur::STATUT_BLOQUE, 'admin_utilisateur_debloquer', $utilisateur);

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/debloquer', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_BLOQUE);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $this->assertSame(Utilisateur::STATUT_ACTIF, $userInDb->getStatutCompte());
        $this->assertNull($userInDb->getForceLogoutAt());

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        $this->assertNotNull($email);
        self::assertEmailAddressContains($email, 'To', 'to-unblock@test.com');
        self::assertEmailSubjectContains($email, 'Votre compte a été débloqué');
        self::assertEmailHtmlBodyContains($email, 'débloqué');
        self::assertEmailHtmlBodyContains($email, 'SE CONNECTER');
    }

    public function testValiderUtilisateurPasseCompteActif(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser(
            'to-validate@test.com',
            'ToValidate',
            Utilisateur::STATUT_EN_ATTENTE_VALIDATION
        );

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(
            Utilisateur::STATUT_EN_ATTENTE_VALIDATION,
            'admin_utilisateur_valider',
            $utilisateur
        );

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/valider', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_VALIDATION);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $this->assertSame(Utilisateur::STATUT_ACTIF, $userInDb->getStatutCompte());
        self::assertEmailCount(0);
    }

    public function testRejeterUtilisateurPasseCompteSupprime(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser(
            'to-reject@test.com',
            'ToReject',
            Utilisateur::STATUT_EN_ATTENTE_VALIDATION
        );

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(
            Utilisateur::STATUT_EN_ATTENTE_VALIDATION,
            'admin_utilisateur_rejeter',
            $utilisateur
        );

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/rejeter', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_VALIDATION);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $this->assertSame(Utilisateur::STATUT_SUPPRIME, $userInDb->getStatutCompte());
        self::assertEmailCount(0);
    }

    public function testRemettreUtilisateurReactiveCompteSupprime(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser('to-restore@test.com', 'ToRestore', Utilisateur::STATUT_SUPPRIME);
        $utilisateur->setForceLogoutAt(new \DateTimeImmutable('-2 hours'));
        $this->em->flush();

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(Utilisateur::STATUT_SUPPRIME, 'admin_utilisateur_remettre', $utilisateur);

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/remettre', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_SUPPRIME);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $this->assertSame(Utilisateur::STATUT_ACTIF, $userInDb->getStatutCompte());
        $this->assertNull($userInDb->getForceLogoutAt());
        self::assertEmailCount(0);
    }

    public function testDocumentStatusRoutesRefuseToModifyModerator(): void
    {
        $moderator = $this->createModerator();
        $targetModerator = $this->createModerator('doc-target-modo@test.com', 'DocTargetModo');

        $this->client->loginUser($moderator);

        $routes = [
            ['suffix' => 'valider-doc', 'token' => 'valider_doc_utilisateur_'],
            ['suffix' => 'rejeter-doc', 'token' => 'rejeter_doc_utilisateur_'],
        ];

        foreach ($routes as $route) {
            $csrfToken = $this->generateCsrfTokenForCurrentClient($route['token'] . $targetModerator->getId(), Utilisateur::STATUT_EN_ATTENTE_DOC);

            $this->client->request('POST', '/admin/utilisateurs/' . $targetModerator->getId() . '/' . $route['suffix'], [
                '_token' => $csrfToken,
            ]);

            $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_DOC);

            $this->em->clear();
            $moderatorInDb = $this->em->getRepository(Utilisateur::class)->find($targetModerator->getId());
            $this->assertSame(Utilisateur::STATUT_ACTIF, $moderatorInDb->getStatutCompte());
        }

        self::assertEmailCount(0);
    }

    public function testValiderDocumentUtilisateurPasseCompteEnAttenteValidationEtSupprimeDocument(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser('validate-doc@test.com', 'ValidateDoc', Utilisateur::STATUT_EN_ATTENTE_DOC);
        $filename = 'validate-doc-' . uniqid('', true) . '.txt';
        $document = $this->createPendingDocument($utilisateur, $filename);
        $documentPath = $this->projectDir . '/var/uploads/identity_documents/' . $filename;

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(
            Utilisateur::STATUT_EN_ATTENTE_DOC,
            'admin_utilisateur_valider_doc',
            $utilisateur
        );

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/valider-doc', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_DOC);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $documentInDb = $this->em->getRepository(DocumentIdentite::class)->find($document->getId());

        $this->assertSame(Utilisateur::STATUT_EN_ATTENTE_VALIDATION, $userInDb->getStatutCompte());
        $this->assertNull($documentInDb);
        $this->assertFileDoesNotExist($documentPath);
        self::assertEmailCount(0);
    }

    public function testRejeterDocumentUtilisateurLaisseCompteEnAttenteDocEtSupprimeDocument(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser('reject-doc@test.com', 'RejectDoc', Utilisateur::STATUT_EN_ATTENTE_DOC);
        $filename = 'reject-doc-' . uniqid('', true) . '.txt';
        $document = $this->createPendingDocument($utilisateur, $filename);
        $documentPath = $this->projectDir . '/var/uploads/identity_documents/' . $filename;

        $this->client->loginUser($moderator);
        $csrfToken = $this->getActionCsrfTokenFromList(
            Utilisateur::STATUT_EN_ATTENTE_DOC,
            'admin_utilisateur_rejeter_doc',
            $utilisateur
        );

        $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/rejeter-doc', [
            '_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_DOC);

        $this->em->clear();
        $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
        $documentInDb = $this->em->getRepository(DocumentIdentite::class)->find($document->getId());

        $this->assertSame(Utilisateur::STATUT_EN_ATTENTE_DOC, $userInDb->getStatutCompte());
        $this->assertNull($documentInDb);
        $this->assertFileDoesNotExist($documentPath);
        self::assertEmailCount(0);
    }

    public function testDocumentStatusRoutesRedirectWhenNoPendingDocumentExists(): void
    {
        $moderator = $this->createModerator();
        $utilisateur = $this->createRegularUser('no-doc@test.com', 'NoDoc', Utilisateur::STATUT_EN_ATTENTE_DOC);

        $this->client->loginUser($moderator);

        $routes = [
            ['suffix' => 'valider-doc', 'route' => 'admin_utilisateur_valider_doc'],
            ['suffix' => 'rejeter-doc', 'route' => 'admin_utilisateur_rejeter_doc'],
        ];

        foreach ($routes as $route) {
            $csrfToken = $this->getActionCsrfTokenFromList(Utilisateur::STATUT_EN_ATTENTE_DOC, $route['route'], $utilisateur);

            $this->client->request('POST', '/admin/utilisateurs/' . $utilisateur->getId() . '/' . $route['suffix'], [
                '_token' => $csrfToken,
            ]);

            $this->assertResponseRedirects('/admin/utilisateurs?statut=' . Utilisateur::STATUT_EN_ATTENTE_DOC);

            $this->em->clear();
            $userInDb = $this->em->getRepository(Utilisateur::class)->find($utilisateur->getId());
            $this->assertSame(Utilisateur::STATUT_EN_ATTENTE_DOC, $userInDb->getStatutCompte());
        }

        self::assertEmailCount(0);
    }
}
