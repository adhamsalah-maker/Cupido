<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Utilisateur;
use App\Entity\ParametresUtilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ParametresControllerTest extends WebTestCase
{
    private function createUser(EntityManagerInterface $em): Utilisateur
    {
        $user = new Utilisateur();
        $user->setEmail(uniqid().'@test.com');
        $user->setPrenom('TestUser');
        $user->setGenre('HOMME');
        $user->setDateNaissance(new \DateTimeImmutable('2000-01-01'));
        $user->setMotDePasse(password_hash('password', PASSWORD_BCRYPT));
        $user->setStatutCompte(Utilisateur::STATUT_ACTIF);

        $params = new ParametresUtilisateur($user);
        $user->setParametres($params);

        $em->persist($user);
        $em->persist($params);
        $em->flush();

        return $user;
    }

    public function testSettingsRequiresAuthentication(): void
    {
        $client = static::createClient();
        $client->request('GET', '/settings');

        $this->assertResponseRedirects('/signin');
    }

    public function testUserCanAccessSettings(): void
    {
        $client = static::createClient();
        $em = $client->getContainer()->get('doctrine')->getManager();

        $user = $this->createUser($em);

        $client->loginUser($user);
        $client->request('GET', '/settings');

        $this->assertResponseIsSuccessful();
    }

    public function testNewUserSettingsDefaultToUnlimitedDistances(): void
    {
        $client = static::createClient();
        $em = $client->getContainer()->get('doctrine')->getManager();

        $user = $this->createUser($em);

        $client->loginUser($user);
        $client->request('GET', '/settings');

        $this->assertResponseIsSuccessful();
        $content = $client->getResponse()->getContent();
        $this->assertStringContainsString('Infini', $content);
        $this->assertStringContainsString('portée illimitée', $content);

        $em->clear();
        $reloadedUser = $em->getRepository(Utilisateur::class)->find($user->getId());
        $this->assertNotNull($reloadedUser);
        $this->assertNotNull($reloadedUser->getParametres());
        $this->assertNull($reloadedUser->getParametres()->getFiltreProximite());
        $this->assertNull($reloadedUser->getParametres()->getVisibiliteDistanceMax());
    }

    public function testUserCanUpdatePreferences(): void
    {
        $client = static::createClient();
        $em = $client->getContainer()->get('doctrine')->getManager();

        $user = $this->createUser($em);

        $client->loginUser($user);
        $client->request('GET', '/settings');

        $client->submitForm('Enregistrer tous mes paramètres', [
            'parametres_complet[filtreGenre]' => 2,//FEMME,
            'parametres_complet[filtreAgeMin]' => 20,
            'parametres_complet[filtreAgeMax]' => 30,
            'parametres_complet[filtreProximite]' => 15,
        ]);

        $this->assertResponseRedirects('/settings');
    }
}
