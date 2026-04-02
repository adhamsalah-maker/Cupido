<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Notification;
use App\Entity\Signalement;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SignalementProfilTest extends WebTestCase {
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void {
        parent::setUp();

        $this->client = static::createClient();
        $this->em     = $this->client->getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->em);
        $metadata   = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->updateSchema($metadata);

        // Nettoyage complet entre chaque test
        $connection = $this->em->getConnection();
        $tables     = $connection->createSchemaManager()->listTableNames();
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

    private function createUser(string $email, string $prenom, string $role = Utilisateur::ROLE_UTILISATEUR): Utilisateur {
        return $this->createTestUser($this->em, [
            'email'        => $email,
            'prenom'       => $prenom,
            'roleMetier'   => $role,
            'statutCompte' => Utilisateur::STATUT_ACTIF,
        ]);
    }

    private function createModerator(string $email = 'moderateur@test.com', string $prenom = 'Modo'): Utilisateur {
        return $this->createUser($email, $prenom, Utilisateur::ROLE_MODERATEUR);
    }

    // TEST 1 : Accès non authentifié, redirection vers la page de connexion

    /**
     * Un utilisateur non connecté qui accède à la page de signalement doit etre redirigé vers la page de login
     */
    public function testAccesNonAuthentifieRedirige(): void {
        $cible = $this->createUser('cible@test.com', 'Cible');

        $this->client->request('GET', '/profil/' . $cible->getId() . '/signaler');

        $this->assertResponseRedirects();
        $location = $this->client->getResponse()->headers->get('Location') ?? '';
        $this->assertStringContainsString('/signin', $location, 'Un visiteur non connecté doit etre redirigé vers /signin.');
    }

    // TEST 2 : Affichage du formulaire de signalement

    /**
     * Un utilisateur connecté accède au formulaire de signalement d'un autre profil
     * Il doit voir le formulaire avec les champs "raison" et "details"
     */
    public function testAffichageFormulaireSignalement(): void {
        $signalant = $this->createUser('signalant@test.com', 'Alice');
        $cible     = $this->createUser('cible@test.com', 'Bob');

        $this->client->loginUser($signalant);
        $crawler = $this->client->request('GET', '/profil/' . $cible->getId() . '/signaler');

        $this->assertResponseIsSuccessful();

        $this->assertGreaterThan(
            0,
            $crawler->filter('select[name*="raison"], select[name*="[raison]"]')->count(),
            'Le champ de sélection de la raison doit etre présent dans le formulaire.'
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('textarea[name*="details"], textarea[name*="[details]"]')->count(),
            'Le champ textarea pour les détails doit etre présent dans le formulaire.'
        );
    }

    // TEST 3 : Signalement valide avec une raison seule

    /**
     * Un utilisateur signale un profil avec une raison valide (sans détails)
     *
     * Vérifications
     * - Redirection vers /discover après succès
     * - Le signalement est persisté en base (TYPE_PROFIL, statut EN_ATTENTE)
     * - La raison correspond exactement à la valeur choisie
     * - L'utilisateur signalant est correct
     */
    public function testSignalerProfilAvecRaisonValide(): void {
        $signalant = $this->createUser('alice@test.com', 'Alice');
        $cible     = $this->createUser('bob@test.com', 'Bob');

        $this->client->loginUser($signalant);

        $crawler = $this->client->request('GET', '/profil/' . $cible->getId() . '/signaler');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Envoyer le signalement')->form([
            'signalement[raison]'   => 'Faux profil',
            'signalement[details]'  => '',
        ]);
        $this->client->submit($form);

        $this->assertResponseRedirects('/discover');

        $this->em->clear();
        $signalement = $this->em->getRepository(Signalement::class)->findOneBy([
            'idCible'   => $cible->getId(),
            'typeCible' => Signalement::TYPE_PROFIL,
        ]);

        $this->assertNotNull($signalement, 'Le signalement doit etre enregistré en base de données.');
        $this->assertSame(Signalement::TYPE_PROFIL, $signalement->getTypeCible());
        $this->assertSame(Signalement::STATUT_EN_ATTENTE, $signalement->getStatut(), 'Le statut initial doit etre EN_ATTENTE.');
        $this->assertSame($signalant->getId(), $signalement->getUtilisateurSignalant()->getId());
        $this->assertSame('Faux profil', $signalement->getRaison());
    }

    // TEST 4 : Signalement valide avec raison + détails complémentaires

    /**
     * Lorsqu'un utilisateur ajoute des détails à son signalement, la raison finale doit etre concaténée sous la forme "Raison - Détails"
     */
    public function testSignalerProfilAvecDetails(): void {
        $signalant = $this->createUser('charlie@test.com', 'Charlie');
        $cible     = $this->createUser('diana@test.com', 'Diana');

        $this->client->loginUser($signalant);

        $crawler = $this->client->request('GET', '/profil/' . $cible->getId() . '/signaler');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Envoyer le signalement')->form([
            'signalement[raison]'   => 'Harcèlement',
            'signalement[details]'  => 'Cette personne m\'a envoyé des messages insultants.',
        ]);
        $this->client->submit($form);

        $this->assertResponseRedirects('/discover');

        $this->em->clear();
        $signalement = $this->em->getRepository(Signalement::class)->findOneBy([
            'idCible'   => $cible->getId(),
            'typeCible' => Signalement::TYPE_PROFIL,
        ]);

        $this->assertNotNull($signalement);
        $this->assertSame(
            "Harcèlement - Cette personne m'a envoyé des messages insultants.",
            $signalement->getRaison(),
            'La raison doit combiner le choix et les détails avec " - ".'
        );
    }

    // TEST 5 : Les modérateurs recoivent une notification

    /**
     * Lorsqu'un profil est signalé, chaque modérateur inscrit en base doit recevoir une notification de type ADMIN
     */
    public function testSignalementNotifieLesModerateurs(): void {
        $signalant  = $this->createUser('eve@test.com', 'Eve');
        $cible      = $this->createUser('frank@test.com', 'Frank');
        $moderateur = $this->createModerator('modo1@test.com', 'Modo1');

        $this->client->loginUser($signalant);

        $crawler = $this->client->request('GET', '/profil/' . $cible->getId() . '/signaler');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Envoyer le signalement')->form([
            'signalement[raison]'  => 'Comportement inapproprié',
            'signalement[details]' => '',
        ]);
        $this->client->submit($form);

        $this->assertResponseRedirects('/discover');

        $this->em->clear();

        // Le modérateur doit avoir recu une notification
        $notification = $this->em->getRepository(Notification::class)->findOneBy([
            'utilisateur' => $moderateur->getId(),
        ]);

        $this->assertNotNull($notification, 'Le modérateur doit recevoir une notification lors d\'un signalement de profil.');
        $this->assertStringContainsString('Frank', $notification->getContenu(), 'La notification doit mentionner le prénom du profil signalé.');
        $this->assertStringContainsString('Eve', $notification->getContenu(), 'La notification doit mentionner le prénom du signalant.');
    }

    // TEST 6 : Plusieurs modérateurs recoivent tous une notification

    /**
     * Si plusieurs modérateurs existent, chacun doit recevoir sa propre notification
     */
    public function testSignalementNotifieTousLesModerateurs(): void {
        $signalant  = $this->createUser('grace@test.com', 'Grace');
        $cible      = $this->createUser('henry@test.com', 'Henry');
        $moderateur1 = $this->createModerator('modo-a@test.com', 'ModoA');
        $moderateur2 = $this->createModerator('modo-b@test.com', 'ModoB');

        $this->client->loginUser($signalant);

        $crawler = $this->client->request('GET', '/profil/' . $cible->getId() . '/signaler');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Envoyer le signalement')->form([
            'signalement[raison]'  => 'Spam / Arnaque',
            'signalement[details]' => '',
        ]);
        $this->client->submit($form);

        $this->assertResponseRedirects('/discover');

        $this->em->clear();

        $notifModo1 = $this->em->getRepository(Notification::class)->findOneBy([
            'utilisateur' => $moderateur1->getId(),
        ]);
        $notifModo2 = $this->em->getRepository(Notification::class)->findOneBy([
            'utilisateur' => $moderateur2->getId(),
        ]);

        $this->assertNotNull($notifModo1, 'ModoA doit recevoir une notification.');
        $this->assertNotNull($notifModo2, 'ModoB doit recevoir une notification.');
    }

    // TEST 7 : Auto-signalement interdit

    /**
     * Un utilisateur ne peut pas se signaler lui-meme
     */
    public function testAutoSignalementInterdit(): void {
        $user = $this->createUser('narcisse@test.com', 'Narcisse');

        $this->client->loginUser($user);

        $this->client->request('GET', '/profil/' . $user->getId() . '/signaler');

        $this->assertResponseRedirects('/discover', null, 'Un utilisateur ne peut pas se signaler lui-meme.');

        $signalement = $this->em->getRepository(Signalement::class)->findOneBy([
            'idCible'   => $user->getId(),
            'typeCible' => Signalement::TYPE_PROFIL,
        ]);
        $this->assertNull($signalement, 'Aucun signalement ne doit etre créé lors d\'un auto-signalement.');
    }

    // TEST 8 : Profil inexistant

    /**
     * Tenter de signaler un profil qui n'existe pas doit retourner une erreur
     */
    public function testSignalerProfilInexistantRetourne404(): void {
        $signalant = $this->createUser('irene@test.com', 'Irene');

        $this->client->loginUser($signalant);
        $this->client->request('GET', '/profil/999999/signaler');

        $this->assertResponseStatusCodeSame(404, 'Un profil inexistant doit retourner une erreur 404.');
    }

    // TEST 9 : Soumission brute avec une raison invalide, formulaire rejeté, pas de signalement créé
    public function testSignalementAvecRaisonInvalidNePersistePas(): void {
        $signalant = $this->createUser('jack@test.com', 'Jack');
        $cible     = $this->createUser('kate@test.com', 'Kate');

        $this->client->loginUser($signalant);

        $crawler = $this->client->request('GET', '/profil/' . $cible->getId() . '/signaler');
        $this->assertResponseIsSuccessful();

        $csrfToken = $crawler->filter('input[type="hidden"]')->reduce(function ($node) {
            return str_contains($node->attr('name') ?? '', '_token');
        })->attr('value') ?? '';

        $this->client->request('POST', '/profil/' . $cible->getId() . '/signaler', [
            'signalement' => [
                'raison'   => 'VALEUR_TOTALEMENT_INVALIDE',
                'details'  => '',
                '_token'   => $csrfToken,
            ],
        ]);

        $this->assertResponseIsSuccessful(
            'Le formulaire avec une raison invalide doit etre réaffiché sans redirection.'
        );
        $this->em->clear();
        $signalement = $this->em->getRepository(Signalement::class)->findOneBy([
            'idCible'   => $cible->getId(),
            'typeCible' => Signalement::TYPE_PROFIL,
        ]);
        $this->assertNull($signalement, 'Aucun signalement ne doit etre créé si la raison est invalide.');
    }
}
