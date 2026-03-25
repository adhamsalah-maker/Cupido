<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Signalement;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels pour la consultation des signalements côté modération.
 * Couvre l'accès, la liste des signalements en attente et le détail d'un signalement.
 */
final class AdminReportsTest extends WebTestCase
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

    private function createModerator(string $email = 'moderateur@test.com', string $prenom = 'Modo'): Utilisateur
    {
        return $this->createTestUser($this->em, [
            'email' => $email,
            'prenom' => $prenom,
            'roleMetier' => Utilisateur::ROLE_MODERATEUR,
        ]);
    }

    private function createRegularUser(string $email, string $prenom): Utilisateur
    {
        return $this->createTestUser($this->em, [
            'email' => $email,
            'prenom' => $prenom,
            'roleMetier' => Utilisateur::ROLE_UTILISATEUR,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
    }

    private function createReport(
        Utilisateur $signalant,
        string $type,
        int $idCible,
        ?string $raison = null,
        string $statut = Signalement::STATUT_EN_ATTENTE,
        ?Utilisateur $moderateur = null,
        ?string $motifDecision = null,
        ?\DateTimeImmutable $date = null
    ): Signalement {
        $report = new Signalement($type, $idCible, $signalant, $raison);

        if ($date !== null) {
            $rp = new \ReflectionProperty($report, 'dateSignalement');
            $rp->setValue($report, $date);
        }

        if ($statut !== Signalement::STATUT_EN_ATTENTE) {
            $moderateur ??= $this->createModerator('moderateur-traitement@test.com', 'ModoTraitement');
            $report->traiter($moderateur, $statut, $motifDecision);
        }

        $this->em->persist($report);
        $this->em->flush();

        return $report;
    }

    public function testReportsListRequiresModeratorRole(): void
    {
        $this->client->request('GET', '/admin/reports');
        $this->assertTrue($this->client->getResponse()->isRedirect());
        $this->assertStringContainsString('/admin', $this->client->getResponse()->headers->get('Location') ?? '');

        $user = $this->createRegularUser('user-reports@test.com', 'UserReports');
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/reports');
        $this->assertResponseStatusCodeSame(403);

        $moderator = $this->createModerator();
        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports');
        $this->assertResponseIsSuccessful();
    }

    public function testReportsDetailRequiresModeratorRole(): void
    {
        $signalant = $this->createRegularUser('signalant-detail@test.com', 'SignalantDetail');
        $report = $this->createReport($signalant, Signalement::TYPE_PROFIL, 42, 'Profil douteux');

        $this->client->request('GET', '/admin/reports/' . $report->getId());
        $this->assertTrue($this->client->getResponse()->isRedirect());
        $this->assertStringContainsString('/admin', $this->client->getResponse()->headers->get('Location') ?? '');

        $user = $this->createRegularUser('user-detail@test.com', 'UserDetail');
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/reports/' . $report->getId());
        $this->assertResponseStatusCodeSame(403);

        $moderator = $this->createModerator('mod-detail@test.com', 'ModoDetail');
        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());
        $this->assertResponseIsSuccessful();
    }

    public function testReportsListShowsEmptyStateWhenNoPendingReports(): void
    {
        $moderator = $this->createModerator();
        $this->client->loginUser($moderator);

        $this->client->request('GET', '/admin/reports');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucun signalement en attente');
    }

    public function testReportsListShowsPendingProfileAndConversationReports(): void
    {
        $moderator = $this->createModerator();
        $alice = $this->createRegularUser('alice-signalements@test.com', 'Alice');
        $bob = $this->createRegularUser('bob-signalements@test.com', 'Bob');

        $profileReport = $this->createReport($alice, Signalement::TYPE_PROFIL, 15, 'Photo suspecte');
        $conversationReport = $this->createReport($bob, Signalement::TYPE_CONVERSATION, 27, 'Harcèlement');

        $this->client->loginUser($moderator);
        $crawler = $this->client->request('GET', '/admin/reports');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Alice');
        $this->assertSelectorTextContains('body', 'Bob');
        $this->assertSelectorTextContains('body', Signalement::TYPE_PROFIL);
        $this->assertSelectorTextContains('body', Signalement::TYPE_CONVERSATION);
        $this->assertSelectorTextContains('body', '#15');
        $this->assertSelectorTextContains('body', '#27');
        $this->assertSelectorTextContains('body', 'Photo suspecte');
        $this->assertSelectorTextContains('body', 'Harcèlement');
        $this->assertCount(2, $crawler->filter('a[href*="/admin/reports/"]'));

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('/admin/reports/' . $profileReport->getId(), $content);
        $this->assertStringContainsString('/admin/reports/' . $conversationReport->getId(), $content);
    }

    public function testReportsListShowsFallbackReasonWhenMissing(): void
    {
        $moderator = $this->createModerator();
        $signalant = $this->createRegularUser('signalant-noraison@test.com', 'SansRaison');
        $this->createReport($signalant, Signalement::TYPE_PROFIL, 99, null);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Non precisee');
    }

    public function testReportsListExcludesProcessedReports(): void
    {
        $moderator = $this->createModerator();
        $signalant = $this->createRegularUser('signalant-exclude@test.com', 'SignalantExclude');

        $pending = $this->createReport($signalant, Signalement::TYPE_PROFIL, 10, 'En attente');
        $processed = $this->createReport(
            $signalant,
            Signalement::TYPE_CONVERSATION,
            20,
            'Déjà traité',
            Signalement::STATUT_REJETE,
            $moderator,
            'RAS'
        );

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports');

        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('/admin/reports/' . $pending->getId(), $content);
        $this->assertStringNotContainsString('/admin/reports/' . $processed->getId(), $content);
        $this->assertStringContainsString('En attente', $content);
        $this->assertStringNotContainsString('Déjà traité', $content);
    }

    public function testReportsListIsOrderedByNewestFirst(): void
    {
        $moderator = $this->createModerator();
        $signalant = $this->createRegularUser('signalant-order@test.com', 'SignalantOrder');

        $older = $this->createReport(
            $signalant,
            Signalement::TYPE_PROFIL,
            1,
            'Plus ancien',
            Signalement::STATUT_EN_ATTENTE,
            null,
            null,
            new \DateTimeImmutable('-2 days')
        );
        $newer = $this->createReport(
            $signalant,
            Signalement::TYPE_CONVERSATION,
            2,
            'Plus récent',
            Signalement::STATUT_EN_ATTENTE,
            null,
            null,
            new \DateTimeImmutable('-1 hour')
        );

        $this->client->loginUser($moderator);
        $crawler = $this->client->request('GET', '/admin/reports');

        $rowsText = $crawler->filter('tbody tr')->each(static fn ($node) => trim($node->text()));
        $this->assertNotEmpty($rowsText);
        $this->assertStringContainsString('Plus récent', $rowsText[0]);
        $this->assertStringContainsString('#' . $newer->getIdCible(), $rowsText[0]);

        $allText = implode("\n", $rowsText);
        $this->assertLessThan(
            strpos($allText, 'Plus ancien'),
            strpos($allText, 'Plus récent')
        );

        $this->assertGreaterThan($older->getDateSignalement(), $newer->getDateSignalement());
    }

    public function testReportsDetailShowsAllMainFieldsForPendingReport(): void
    {
        $moderator = $this->createModerator();
        $signalant = $this->createRegularUser('signalant-fields@test.com', 'SignalantFields');
        $report = $this->createReport($signalant, Signalement::TYPE_CONVERSATION, 321, 'Spam agressif');

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Détail du signalement');
        $this->assertSelectorTextContains('body', (string) $report->getId());
        $this->assertSelectorTextContains('body', 'SignalantFields');
        $this->assertSelectorTextContains('body', 'signalant-fields@test.com');
        $this->assertSelectorTextContains('body', Signalement::TYPE_CONVERSATION);
        $this->assertSelectorTextContains('body', '321');
        $this->assertSelectorTextContains('body', 'Spam agressif');
        $this->assertSelectorTextContains('body', 'En attente');
    }

    public function testReportsDetailShowsFallbackReasonWhenMissing(): void
    {
        $moderator = $this->createModerator();
        $signalant = $this->createRegularUser('signalant-detail-noraison@test.com', 'SignalantDetailNoRaison');
        $report = $this->createReport($signalant, Signalement::TYPE_PROFIL, 654, null);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Non précisée');
    }

    public function testReportsDetailRedirectsWhenReportDoesNotExist(): void
    {
        $moderator = $this->createModerator();
        $this->client->loginUser($moderator);

        $this->client->request('GET', '/admin/reports/999999');

        $this->assertResponseRedirects('/admin/reports');
    }

    public function testReportsDetailRedirectsWhenReportAlreadyProcessed(): void
    {
        $moderator = $this->createModerator();
        $signalant = $this->createRegularUser('signalant-processed@test.com', 'SignalantProcessed');
        $report = $this->createReport(
            $signalant,
            Signalement::TYPE_PROFIL,
            111,
            'Profil déjà modéré',
            Signalement::STATUT_TRAITE_NON_BLOQUE,
            $moderator,
            'Aucune action'
        );

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());

        $this->assertResponseRedirects('/admin/reports');
    }
}
