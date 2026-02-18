<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use App\Tests\Traits\TestUserTrait;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests fonctionnels pour la configuration des notifications.
 * Couvre la modification des types de notifications (messages, matchs, recommandations)
 * et le mode de réception (email).
 */
final class ConfigurationNotificationControllerTest extends WebTestCase
{
    use TestUserTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        // Désactive l'envoi de mails pendant les tests
        $_ENV['MAILER_DSN'] = $_ENV['MAILER_DSN'] ?? 'null://null';
        $_SERVER['MAILER_DSN'] = $_ENV['MAILER_DSN'];
        putenv('MAILER_DSN=' . $_ENV['MAILER_DSN']);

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
     * Vérifie que la page de configuration des notifications n'est pas accessible sans connexion.
     */
    public function testSettingsRequireAuthentication(): void
    {
        $this->client->request('GET', '/settings');
        $this->assertResponseRedirects('/signin');
    }

    /**
     * Vérifie que le formulaire s'affiche correctement avec les valeurs actuelles des paramètres.
     */
    public function testSettingsPageDisplaysCurrentParameters(): void
    {
        $user = $this->createTestUser($this->em, [
            'email' => 'user@example.com',
            'prenom' => 'TestUser',
            'statutCompte' => Utilisateur::STATUT_ACTIF
        ]);

        // Créer manuellement les paramètres si nécessaire
        $params = $user->getParametres();
        if ($params === null) {
            $params = new ParametresUtilisateur($user);
            $user->setParametres($params);
            $this->em->persist($params);
        }

        // Modifier les paramètres par défaut
        $params->setNotifMessages(false);
        $params->setNotifMatchs(true);
        $params->setNotifProfilsRecommandes(false);
        $params->setNotifEmail(true);
        $this->em->flush();

        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/settings');
        $this->assertResponseIsSuccessful();

        // Vérifier que la page contient le formulaire
        $this->assertSelectorExists('form');

        // Vérifier la présence des champs de notifications
        $this->assertSelectorExists('input[name="parametres_complet[notifMessages]"]');
        $this->assertSelectorExists('input[name="parametres_complet[notifMatchs]"]');
        $this->assertSelectorExists('input[name="parametres_complet[notifProfilsRecommandes]"]');
        $this->assertSelectorExists('input[name="parametres_complet[notifEmail]"]');
    }

    /**
     * Vérifie qu'un utilisateur peut modifier ses préférences de types de notifications.
     */
    public function testUserCanUpdateNotificationTypePreferences(): void
    {
        $user = $this->createTestUser($this->em, [
            'email' => 'user@example.com',
            'prenom' => 'TestUser',
            'statutCompte' => Utilisateur::STATUT_ACTIF
        ]);
        $userId = $user->getId();

        // Créer manuellement les paramètres si nécessaire
        $params = $user->getParametres();
        if ($params === null) {
            $params = new ParametresUtilisateur($user);
            $user->setParametres($params);
            $this->em->persist($params);
            $this->em->flush();
        }

        // Valeurs initiales
        $this->assertTrue($params->isNotifMessages());
        $this->assertTrue($params->isNotifMatchs());
        $this->assertTrue($params->isNotifProfilsRecommandes());
        $this->assertFalse($params->isNotifEmail());

        $this->client->loginUser($user);

        // Récupérer le formulaire
        $crawler = $this->client->request('GET', '/settings');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Enregistrer')->form();

        // Modifier les paramètres
        $form['parametres_complet[notifMessages]'] = false;
        $form['parametres_complet[notifMatchs]'] = false;
        $form['parametres_complet[notifProfilsRecommandes]'] = true;
        $form['parametres_complet[notifEmail]'] = false;

        $this->client->submit($form);
        $this->assertResponseRedirects('/settings');

        // Vérifier le message de succès
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.text-green-800', 'Vos paramètres ont été enregistrés avec succès');

        // Recharger l'utilisateur et vérifier les modifications en base
        $this->em->clear();
        $userReloaded = $this->em->getRepository(Utilisateur::class)->find($userId);
        $this->assertNotNull($userReloaded);
        $paramsReloaded = $userReloaded->getParametres();
        $this->assertNotNull($paramsReloaded);

        $this->assertFalse($paramsReloaded->isNotifMessages());
        $this->assertFalse($paramsReloaded->isNotifMatchs());
        $this->assertTrue($paramsReloaded->isNotifProfilsRecommandes());
        $this->assertFalse($paramsReloaded->isNotifEmail());
    }

    /**
     * Vérifie qu'un utilisateur peut activer/désactiver la réception par email.
     */
    public function testUserCanToggleEmailNotifications(): void
    {
        $user = $this->createTestUser($this->em, [
            'email' => 'user@example.com',
            'prenom' => 'TestUser',
            'statutCompte' => Utilisateur::STATUT_ACTIF
        ]);
        $userId = $user->getId();

        // Créer manuellement les paramètres si nécessaire
        $params = $user->getParametres();
        if ($params === null) {
            $params = new ParametresUtilisateur($user);
            $user->setParametres($params);
            $this->em->persist($params);
            $this->em->flush();
        }

        $this->assertFalse($params->isNotifEmail());

        $this->client->loginUser($user);

        // Activer les notifications par email
        $crawler = $this->client->request('GET', '/settings');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['parametres_complet[notifEmail]'] = true;

        $this->client->submit($form);
        $this->assertResponseRedirects('/settings');

        // Vérifier en base
        $this->em->clear();
        $userReloaded = $this->em->getRepository(Utilisateur::class)->find($userId);
        $paramsReloaded = $userReloaded->getParametres();
        $this->assertTrue($paramsReloaded->isNotifEmail());

        // Désactiver à nouveau
        $crawler = $this->client->request('GET', '/settings');
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['parametres_complet[notifEmail]'] = false;

        $this->client->submit($form);
        $this->assertResponseRedirects('/settings');

        // Vérifier en base
        $this->em->clear();
        $userReloaded = $this->em->getRepository(Utilisateur::class)->find($userId);
        $paramsReloaded = $userReloaded->getParametres();
        $this->assertFalse($paramsReloaded->isNotifEmail());
    }
}
