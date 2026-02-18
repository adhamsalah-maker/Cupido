<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\CentreInteret;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

final class CentreInteretFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        $noms = [
            'Cinéma', 'Musique', 'Sport', 'Voyage', 'Cuisine', 'Lecture',
            'Jeux vidéo', 'Art', 'Photographie', 'Randonnée', 'Danse', 'Séries',
            'Animaux', 'Tech', 'Mode', 'Nature', 'Fitness', 'Théâtre',
        ];

        foreach ($noms as $nom) {
            if (!$manager->getRepository(CentreInteret::class)->findOneBy(['nom' => $nom])) {
                $ci = new CentreInteret();
                $ci->setNom($nom);
                $manager->persist($ci);
            }
        }

        $manager->flush();
    }
}
