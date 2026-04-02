<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Message;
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

    private function createMessage(
        \App\Entity\Conversation $conversation,
        Utilisateur $auteur,
        string $contenu,
        ?\DateTimeImmutable $dateEnvoi = null
    ): Message {
        $message = new Message($conversation, $auteur, $contenu);

        if ($dateEnvoi !== null) {
            $rp = new \ReflectionProperty($message, 'dateEnvoi');
            $rp->setValue($message, $dateEnvoi);
        }

        $this->em->persist($message);
        $this->em->flush();

        return $message;
    }

    private function getDecisionCsrfToken(Signalement $report): string
    {
        $crawler = $this->client->request('GET', '/admin/reports/' . $report->getId());
        $this->assertResponseIsSuccessful();

        return $crawler->selectButton('block')->form()->get('_csrf_token')->getValue();
    }

    private function assertBlockedEmailWasSentTo(string $recipientEmail, string $prenom, string $reason): void
    {
        self::assertEmailCount(1);

        $email = self::getMailerMessage();
        $this->assertNotNull($email, 'Le mail de suspension doit être capturé par le mailer de test.');

        self::assertEmailAddressContains($email, 'To', $recipientEmail);
        self::assertEmailSubjectContains($email, 'Votre compte a été suspendu');
        self::assertEmailHtmlBodyContains($email, 'Bonjour ' . $prenom);
        self::assertEmailHtmlBodyContains($email, $reason);
        self::assertEmailHtmlBodyContains($email, 'contester cette suspension');
        self::assertEmailHtmlBodyContains($email, 'moderateur@ohmycupido.tech');
        self::assertEmailHtmlBodyContains($email, 'CONTACTER LE MODÉRATEUR');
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
        $this->assertSelectorTextContains('body', 'Non précisée');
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

        // Le titre de la page (dans le twig : "Detail du signalement")
        $this->assertSelectorTextContains('body', 'Detail du signalement');

        // L'ID du signalement
        $this->assertSelectorTextContains('body', (string) $report->getId());

        // Le prénom et l'email du signalant
        $this->assertSelectorTextContains('body', 'SignalantFields');
        $this->assertSelectorTextContains('body', 'signalant-fields@test.com');

        // Le type cible
        $this->assertSelectorTextContains('body', Signalement::TYPE_CONVERSATION);

        // L'ID cible
        $this->assertSelectorTextContains('body', '321');

        // La raison
        $this->assertSelectorTextContains('body', 'Spam agressif');

        // Pas de statut "En attente" dans ce template — on vérifie le formulaire de décision à la place
        $this->assertSelectorExists('form[action*="decide"]');
        $this->assertSelectorExists('button[value="block"]');
        $this->assertSelectorExists('button[value="no_block"]');
        $this->assertSelectorExists('textarea[name="reason"]');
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

    public function testReportsDetailForProfileReportShowsLinksToSignalantAndReportedProfile(): void
    {
        $moderator = $this->createModerator('mod-profile-links@test.com', 'ModoProfileLinks');
        $signalant = $this->createRegularUser('signalant-profile-links@test.com', 'SignalantProfileLinks');
        $cible = $this->createRegularUser('cible-profile-links@test.com', 'CibleProfileLinks');
        $report = $this->createReport($signalant, Signalement::TYPE_PROFIL, $cible->getId(), 'Photo truquée');

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Voir profil du signalant', $content);
        $this->assertStringContainsString('Voir profil signalé', $content);
        $this->assertStringContainsString('/admin/utilisateurs/' . $signalant->getId(), $content);
        $this->assertStringContainsString('/admin/utilisateurs/' . $cible->getId(), $content);
        $this->assertStringNotContainsString('/admin/conversations/', $content);
    }

    public function testReportsDetailForProfileReportKeepsOnlySignalantLinkWhenTargetProfileIsMissing(): void
    {
        $moderator = $this->createModerator('mod-profile-missing@test.com', 'ModoProfileMissing');
        $signalant = $this->createRegularUser('signalant-profile-missing@test.com', 'SignalantProfileMissing');
        $report = $this->createReport($signalant, Signalement::TYPE_PROFIL, 999999, 'Cible supprimée');

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Voir profil du signalant', $content);
        $this->assertStringContainsString('/admin/utilisateurs/' . $signalant->getId(), $content);
        $this->assertStringNotContainsString('Voir profil signalé', $content);
        $this->assertStringNotContainsString('/admin/conversations/', $content);
    }

    public function testReportsDetailForConversationReportShowsParticipantLinksAndHistoryButton(): void
    {
        $moderator = $this->createModerator('mod-conv-links@test.com', 'ModoConvLinks');
        $signalant = $this->createRegularUser('signalant-conv-links@test.com', 'SignalantConvLinks');
        $cible = $this->createRegularUser('cible-conv-links@test.com', 'CibleConvLinks');

        $convRepo = static::getContainer()->get(\App\Repository\ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($signalant, $cible, $this->em);
        $report = $this->createReport($signalant, Signalement::TYPE_CONVERSATION, $conversation->getId(), 'Conversation toxique');

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Voir profil du signalant', $content);
        $this->assertStringContainsString('Voir profil de CibleConvLinks', $content);
        $this->assertStringContainsString('Voir l\'historique de la conversation', $content);
        $this->assertStringContainsString('/admin/utilisateurs/' . $signalant->getId(), $content);
        $this->assertStringContainsString('/admin/utilisateurs/' . $cible->getId(), $content);
        $this->assertStringContainsString('/admin/conversations/' . $conversation->getId(), $content);
    }

    public function testReportsDetailForConversationReportKeepsOnlySignalantLinkWhenConversationIsMissing(): void
    {
        $moderator = $this->createModerator('mod-conv-missing@test.com', 'ModoConvMissing');
        $signalant = $this->createRegularUser('signalant-conv-missing@test.com', 'SignalantConvMissing');
        $report = $this->createReport($signalant, Signalement::TYPE_CONVERSATION, 999999, 'Conversation introuvable');

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/reports/' . $report->getId());

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Voir profil du signalant', $content);
        $this->assertStringContainsString('/admin/utilisateurs/' . $signalant->getId(), $content);
        $this->assertStringNotContainsString('Voir l\'historique de la conversation', $content);
        $this->assertStringNotContainsString('/admin/conversations/999999', $content);
    }

    public function testModeratorCanViewReportedUserProfileDetail(): void
    {
        $moderator = $this->createModerator('mod-user-detail@test.com', 'ModoUserDetail');
        $utilisateur = $this->createRegularUser('reported-user@test.com', 'ReportedUser');
        $utilisateur->setVille('Paris');
        $utilisateur->setGenre('FEMME');
        $utilisateur->setDescription('Description détaillée');
        $utilisateur->setPhotoProfil('main-photo.jpg');
        $utilisateur->setPhotos(['photo-1.jpg', 'photo-2.jpg']);
        $this->em->flush();

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/utilisateurs/' . $utilisateur->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Profil utilisateur');
        $this->assertSelectorTextContains('body', 'ReportedUser');
        $this->assertSelectorTextContains('body', 'reported-user@test.com');
        $this->assertSelectorTextContains('body', 'Paris');
        $this->assertSelectorTextContains('body', 'FEMME');
        $this->assertSelectorTextContains('body', 'Description détaillée');
        $this->assertSelectorTextContains('body', 'main-photo.jpg');
        $this->assertSelectorTextContains('body', 'photo-1.jpg');
        $this->assertSelectorTextContains('body', 'photo-2.jpg');
    }

    public function testReportedUserProfileDetailReturns404WhenUserDoesNotExist(): void
    {
        $moderator = $this->createModerator('mod-user-404@test.com', 'ModoUser404');
        $this->client->loginUser($moderator);

        $this->client->request('GET', '/admin/utilisateurs/999999');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testModeratorCanViewConversationHistoryFromReportContext(): void
    {
        $moderator = $this->createModerator('mod-conv-history@test.com', 'ModoConvHistory');
        $signalant = $this->createRegularUser('signalant-conv-history@test.com', 'SignalantConvHistory');
        $cible = $this->createRegularUser('cible-conv-history@test.com', 'CibleConvHistory');

        $convRepo = static::getContainer()->get(\App\Repository\ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($signalant, $cible, $this->em);
        $conversation->bloquer($signalant);
        $this->em->flush();

        $this->createMessage($conversation, $signalant, 'Premier message', new \DateTimeImmutable('-2 hours'));
        $this->createMessage($conversation, $cible, 'Réponse du second participant', new \DateTimeImmutable('-1 hour'));

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/conversations/' . $conversation->getId());

        $content = (string) $this->client->getResponse()->getContent();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Historique de la conversation');
        $this->assertSelectorTextContains('body', 'SignalantConvHistory');
        $this->assertSelectorTextContains('body', 'CibleConvHistory');
        $this->assertSelectorTextContains('body', 'Premier message');
        $this->assertSelectorTextContains('body', 'Réponse du second participant');
        $this->assertStringContainsString('BLOQUÉE', $content);
    }

    public function testConversationHistoryShowsEmptyStateWhenThereAreNoMessages(): void
    {
        $moderator = $this->createModerator('mod-conv-empty@test.com', 'ModoConvEmpty');
        $signalant = $this->createRegularUser('signalant-conv-empty@test.com', 'SignalantConvEmpty');
        $cible = $this->createRegularUser('cible-conv-empty@test.com', 'CibleConvEmpty');

        $convRepo = static::getContainer()->get(\App\Repository\ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($signalant, $cible, $this->em);

        $this->client->loginUser($moderator);
        $this->client->request('GET', '/admin/conversations/' . $conversation->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Aucun message dans cette conversation.');
    }

    public function testConversationHistoryReturns404WhenConversationDoesNotExist(): void
    {
        $moderator = $this->createModerator('mod-conv-404@test.com', 'ModoConv404');
        $this->client->loginUser($moderator);

        $this->client->request('GET', '/admin/conversations/999999');

        $this->assertResponseStatusCodeSame(404);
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

    /**
     * TEST : Traitement d'un signalement avec décision BLOCAGE.
     * Scénario : Un modérateur traite un signalement de conversation et décide de bloquer.
     * Vérification :
     * - Le statut du signalement passe à TRAITE_BLOQUE
     * - Le moderateur et le motif sont enregistrés en base
     * - L'utilisateur ciblé est bloqué
     * - Une notification est envoyée à l'utilisateur ciblé
     * - Redirection vers /admin/reports
     */
    public function testDeciderBlocageTraiteSignalementEtBloqueUtilisateur(): void
    {
        $moderator = $this->createModerator();
        $signalant = $this->createRegularUser('signalant-block@test.com', 'Signalant');
        $cible     = $this->createRegularUser('cible-block@test.com', 'Cible');

        $convRepo = static::getContainer()->get(\App\Repository\ConversationRepository::class);
        $conversation = $convRepo->findOrCreate($signalant, $cible, $this->em);

        $report = $this->createReport(
            $signalant,
            Signalement::TYPE_CONVERSATION,
            $conversation->getId(),
            'Propos haineux'
        );

        $this->client->loginUser($moderator);
        $csrfToken = $this->getDecisionCsrfToken($report);

        $this->client->request('POST', '/admin/reports/' . $report->getId() . '/decide', [
            'decision'    => 'block',
            'reason'      => 'Comportement inacceptable',
            '_csrf_token' => $csrfToken,
        ]);

        $this->assertResponseRedirects('/admin/reports');

        $this->em->clear();
        $reportEnBase = $this->em->getRepository(Signalement::class)->find($report->getId());

        $this->assertSame(Signalement::STATUT_TRAITE_BLOQUE, $reportEnBase->getStatut());
        $this->assertSame('Comportement inacceptable', $reportEnBase->getMotifDecision());
        $this->assertNotNull($reportEnBase->getModerateur());
        $this->assertSame($moderator->getId(), $reportEnBase->getModerateur()->getId());
        $this->assertNotNull($reportEnBase->getDateTraitement());

        $cibleEnBase = $this->em->getRepository(\App\Entity\Utilisateur::class)->find($cible->getId());
        $this->assertSame(\App\Entity\Utilisateur::STATUT_BLOQUE, $cibleEnBase->getStatutCompte());

        $notification = $this->em->getRepository(\App\Entity\Notification::class)->findOneBy([
            'utilisateur' => $cible->getId(),
        ]);
        $this->assertNotNull($notification, 'Une notification doit être envoyée à l\'utilisateur bloqué.');
        $this->assertStringContainsString('Comportement inacceptable', $notification->getContenu());

        $this->assertBlockedEmailWasSentTo('cible-block@test.com', 'Cible', 'Comportement inacceptable');
    }

    public function testDeciderBlocageProfilEnvoieMailDeContestationAuProfilCible(): void
    {
        $moderator = $this->createModerator('mod-profile-block@test.com', 'ModoProfileBlock');
        $signalant = $this->createRegularUser('signalant-profile-block@test.com', 'SignalantProfileBlock');
        $cible = $this->createRegularUser('cible-profile-block@test.com', 'CibleProfileBlock');

        $report = $this->createReport(
            $signalant,
            Signalement::TYPE_PROFIL,
            $cible->getId(),
            'Usurpation de profil'
        );

        $this->client->loginUser($moderator);
        $csrfToken = $this->getDecisionCsrfToken($report);

        $this->client->request('POST', '/admin/reports/' . $report->getId() . '/decide', [
            '_csrf_token' => $csrfToken,
            'decision' => 'block',
            'reason' => 'Récidive après plusieurs avertissements',
        ]);

        $this->assertResponseRedirects('/admin/reports');

        $this->em->clear();
        $cibleEnBase = $this->em->getRepository(Utilisateur::class)->find($cible->getId());
        $this->assertNotNull($cibleEnBase);
        $this->assertSame(Utilisateur::STATUT_BLOQUE, $cibleEnBase->getStatutCompte());

        $this->assertBlockedEmailWasSentTo(
            'cible-profile-block@test.com',
            'CibleProfileBlock',
            'Récidive après plusieurs avertissements'
        );
    }

    /**
     * TEST : Traitement d'un signalement avec décision NON-BLOCAGE.
     * Scénario : Un modérateur traite un signalement et décide de ne pas bloquer.
     * Vérification :
     * - Le statut passe à TRAITE_NON_BLOQUE
     * - Le moderateur et le motif sont enregistrés
     * - L'utilisateur signalant reçoit une notification
     * - Redirection vers /admin/reports
     */
    public function testDeciderNonBlocageTraiteSignalement(): void
    {
        $moderator = $this->createModerator('mod-nonblock@test.com', 'ModoNonBlock');
        $signalant = $this->createRegularUser('signalant-nonblock@test.com', 'SignalantNonBlock');

        $report = $this->createReport(
            $signalant,
            Signalement::TYPE_PROFIL,
            999,
            'Profil suspect'
        );

        $this->client->loginUser($moderator);
        $csrfToken = $this->getDecisionCsrfToken($report);

        $this->client->request('POST', '/admin/reports/' . $report->getId() . '/decide', [
            '_csrf_token' => $csrfToken,
            'decision'    => 'no_block',
            'reason'      => 'Aucune infraction constatée',
        ]);

        $this->assertResponseRedirects('/admin/reports');

        $this->em->clear();
        $reportEnBase = $this->em->getRepository(Signalement::class)->find($report->getId());

        $this->assertSame(Signalement::STATUT_TRAITE_NON_BLOQUE, $reportEnBase->getStatut());
        $this->assertSame('Aucune infraction constatée', $reportEnBase->getMotifDecision());
        $this->assertNotNull($reportEnBase->getModerateur());
        $this->assertNotNull($reportEnBase->getDateTraitement());

        $notification = $this->em->getRepository(\App\Entity\Notification::class)->findOneBy([
            'utilisateur' => $signalant->getId(),
        ]);
        $this->assertNotNull($notification, 'Le signalant doit être notifié de la décision.');
        $this->assertStringContainsString('Aucune infraction constatée', $notification->getContenu());

        self::assertEmailCount(0);
    }

    public function testDeciderBlocageSansUtilisateurCibleNenvoiePasDeMail(): void
    {
        $moderator = $this->createModerator('mod-missing-target@test.com', 'ModoMissingTarget');
        $signalant = $this->createRegularUser('signalant-missing-target@test.com', 'SignalantMissingTarget');
        $report = $this->createReport(
            $signalant,
            Signalement::TYPE_PROFIL,
            999999,
            'Compte introuvable'
        );

        $this->client->loginUser($moderator);
        $csrfToken = $this->getDecisionCsrfToken($report);

        $this->client->request('POST', '/admin/reports/' . $report->getId() . '/decide', [
            '_csrf_token' => $csrfToken,
            'decision' => 'block',
            'reason' => 'Blocage administratif',
        ]);

        $this->assertResponseRedirects('/admin/reports');

        $this->em->clear();
        $reportEnBase = $this->em->getRepository(Signalement::class)->find($report->getId());
        $this->assertSame(Signalement::STATUT_TRAITE_BLOQUE, $reportEnBase->getStatut());
        $this->assertSame('Blocage administratif', $reportEnBase->getMotifDecision());

        self::assertEmailCount(0);
    }

    /**
     * TEST : Refus si motif vide.
     * Scénario : Le modérateur soumet le formulaire sans motif.
     * Vérification : Redirection vers le détail avec message d'erreur, signalement non modifié.
     */
    public function testDeciderSansMotifEchoue(): void
    {
        $moderator = $this->createModerator('mod-nomotif@test.com', 'ModoNoMotif');
        $signalant = $this->createRegularUser('signalant-nomotif@test.com', 'SignalantNoMotif');
        $report    = $this->createReport($signalant, Signalement::TYPE_PROFIL, 1, 'Test');

        $this->client->loginUser($moderator);
        $csrfToken = $this->getDecisionCsrfToken($report);

        $this->client->request('POST', '/admin/reports/' . $report->getId() . '/decide', [
            '_csrf_token' => $csrfToken,
            'decision'    => 'block',
            'reason'      => '',
        ]);

        $this->assertResponseRedirects('/admin/reports/' . $report->getId());

        $this->em->clear();
        $reportEnBase = $this->em->getRepository(Signalement::class)->find($report->getId());
        $this->assertSame(Signalement::STATUT_EN_ATTENTE, $reportEnBase->getStatut());
        self::assertEmailCount(0);
    }

    /**
     * TEST : Refus si CSRF invalide.
     * Scénario : Soumission avec un token invalide.
     * Vérification : HTTP 403.
     */
    public function testDeciderAvecCsrfInvalideEchoue(): void
    {
        $moderator = $this->createModerator('mod-csrf@test.com', 'ModoCsrf');
        $signalant = $this->createRegularUser('signalant-csrf@test.com', 'SignalantCsrf');
        $report    = $this->createReport($signalant, Signalement::TYPE_PROFIL, 1, 'Test');

        $this->client->loginUser($moderator);

        $this->client->request('POST', '/admin/reports/' . $report->getId() . '/decide', [
            '_csrf_token' => 'token_invalide',
            'decision'    => 'block',
            'reason'      => 'Motif valide',
        ]);

        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * TEST : Refus si décision invalide.
     * Scénario : Valeur inconnue dans le champ decision.
     * Vérification : Redirection vers le détail, signalement non modifié.
     */
    public function testDeciderAvecDecisionInvalideEchoue(): void
    {
        $moderator = $this->createModerator('mod-invalid@test.com', 'ModoInvalid');
        $signalant = $this->createRegularUser('signalant-invalid@test.com', 'SignalantInvalid');
        $report    = $this->createReport($signalant, Signalement::TYPE_PROFIL, 1, 'Test');

        $this->client->loginUser($moderator);
        $csrfToken = $this->getDecisionCsrfToken($report);

        $this->client->request('POST', '/admin/reports/' . $report->getId() . '/decide', [
            '_csrf_token' => $csrfToken,
            'decision'    => 'supprimer_tout',
            'reason'      => 'Motif valide',
        ]);

        $this->assertResponseRedirects('/admin/reports/' . $report->getId());

        $this->em->clear();
        $reportEnBase = $this->em->getRepository(Signalement::class)->find($report->getId());
        $this->assertSame(Signalement::STATUT_EN_ATTENTE, $reportEnBase->getStatut());
        self::assertEmailCount(0);
    }
}
