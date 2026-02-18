<?php

declare(strict_types=1);

namespace App\Tests\Traits;

use App\Entity\ParametresUtilisateur;
use App\Entity\Utilisateur;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Faker\Factory;
use Faker\Generator;

trait TestUserTrait {
    private ?Generator $faker = null;

    protected function getFaker(): Generator {
        if ($this->faker === null) {
            $this->faker = Factory::create('fr_FR');
        }

        return $this->faker;
    }

    /**
     * @throws \DateMalformedStringException
     */
    protected function createTestUser(EntityManagerInterface $em, array $overrides = []): Utilisateur {
        $faker = $this->getFaker();

        $user = new Utilisateur();

        $user->setPrenom($overrides['prenom'] ?? $faker->firstName());
        $user->setEmail($overrides['email'] ?? $faker->unique()->email());
        $plainPassword = $overrides['motDePasse'] ?? 'Test123!';
        
        $hasher = null;
        try {
            if (method_exists($this, 'getContainer')) {
                $hasher = $this->getContainer()->get('security.user_password_hasher');
            } elseif (property_exists($this, 'container') && $this->container) {
                $hasher = $this->container->get('security.user_password_hasher');
            }
        } catch (\Exception $e) {
        }

        if ($hasher) {
            $user->setMotDePasse($hasher->hashPassword($user, $plainPassword));
        } else {
            $user->setMotDePasse($plainPassword);
        }

        if (isset($overrides['dateNaissance'])) {
            $user->setDateNaissance($overrides['dateNaissance']);
        } elseif (isset($overrides['age'])) {
            $age = (int)$overrides['age'];
            $date = (new DateTimeImmutable())->modify("-{$age} years");
            $user->setDateNaissance($date);
        } else {
            $dateNaissance = DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-50 years', '-18 years'));
            $user->setDateNaissance($dateNaissance);
        }

        $user->setGenre($overrides['genre'] ?? $faker->randomElement(['HOMME', 'FEMME']));
        $user->setRoleMetier($overrides['roleMetier'] ?? Utilisateur::ROLE_UTILISATEUR);
        $user->setStatutCompte($overrides['statutCompte'] ?? Utilisateur::STATUT_ACTIF);

        if (isset($overrides['statutVisibilite']) || isset($overrides['filtreGenre']) || isset($overrides['filtreAgeMin']) || isset($overrides['filtreAgeMax']) || isset($overrides['filtreProximite'])) {
            $parametres = $user->getParametres();
            if ($parametres === null) {
                $parametres = new ParametresUtilisateur($user);
                $user->setParametres($parametres);
            }

            if (isset($overrides['statutVisibilite'])) {
                $visible = $overrides['statutVisibilite'];
                $visibiliteVal = $visible === false || $visible === 'INVISIBLE'
                    ? ParametresUtilisateur::VISIBILITE_INVISIBLE
                    : ParametresUtilisateur::VISIBILITE_TOUT_LE_MONDE;

                $parametres->setVisibiliteProfil($visibiliteVal);
            }

            if (isset($overrides['filtreGenre'])) {
                $parametres->setFiltreGenre($overrides['filtreGenre']);
            }
            if (isset($overrides['filtreAgeMin'])) {
                $parametres->setFiltreAgeMin((int)$overrides['filtreAgeMin']);
            }
            if (isset($overrides['filtreAgeMax'])) {
                $parametres->setFiltreAgeMax((int)$overrides['filtreAgeMax']);
            }
            if (isset($overrides['filtreProximite'])) {
                $parametres->setFiltreProximite((int)$overrides['filtreProximite']);
            }
        }

        if (isset($overrides['ville'])) {
            $user->setVille($overrides['ville']);
        }

        if (isset($overrides['description'])) {
            $user->setDescription($overrides['description']);
        }

        $em->persist($user);
        $em->flush();

        return $user;
    }
}
