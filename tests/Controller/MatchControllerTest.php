<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Like;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class MatchControllerTest extends WebTestCase
{
    public function testMatchesPageShowsOnlyReciprocalLikesAndChatLink(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        // 1) Créer 3 utilisateurs
        $userA = $this->createUser($em, 'a@test.com', 'Adham');
        $userB = $this->createUser($em, 'b@test.com', 'Basma');
        $userC = $this->createUser($em, 'c@test.com', 'Celine');

        // 2) Likes : A<->B = match, A->C = pas match
        $likeAB = new Like($userA, $userB);
        $likeAB->setEstMatch(true);

        $likeBA = new Like($userB, $userA);
        $likeBA->setEstMatch(true);

        $likeAC = new Like($userA, $userC);
        $likeAC->setEstMatch(false);

        $em->persist($likeAB);
        $em->persist($likeBA);
        $em->persist($likeAC);
        $em->flush();

        // 3) Se connecter en tant que userA
        $client->loginUser($userA);

        // 4) Aller sur /matches
        $crawler = $client->request('GET', '/matches');
        $this->assertResponseIsSuccessful();

        // 5) Vérifier : B apparait, C n'apparait pas
        $this->assertStringContainsString('Basma', $client->getResponse()->getContent());
        $this->assertStringNotContainsString('Celine', $client->getResponse()->getContent());

        // 6) Vérifier : lien "Envoyer un message" existe vers B
        $link = $crawler->filter('a[href*="/chat/"]')->first();
        $this->assertGreaterThan(0, $link->count());
    }

    private function createUser(EntityManagerInterface $em, string $email, string $prenom): Utilisateur
    {
        $user = new Utilisateur();
        $user->setEmail($email);
        $user->setPrenom($prenom);

        // champs obligatoires dans ton entity
        $user->setDateNaissance(new \DateTimeImmutable('2000-01-01'));
        $user->setMotDePasse('fake_hash'); // ok pour tests si pas de vérif hash

        // important : statut actif sinon ton UserStatusChecker peut bloquer
        $user->setStatutCompte(Utilisateur::STATUT_ACTIF);

        $em->persist($user);
        $em->flush();

        return $user;
    }
}
