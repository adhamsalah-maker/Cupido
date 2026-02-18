<?php

namespace App\EventListener;

use App\Entity\Utilisateur;
use App\Service\GeoUtils;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Event\LifecycleEventArgs;

#[AsEntityListener(event: Events::prePersist, method: 'prePersist', entity: Utilisateur::class)]
#[AsEntityListener(event: Events::preUpdate,  method: 'preUpdate',  entity: Utilisateur::class)]
class UserLocationListener {
    private GeoUtils $geoUtils;

    public function __construct(GeoUtils $geoUtils) {
        $this->geoUtils = $geoUtils;
    }

    public function prePersist(Utilisateur $user, LifecycleEventArgs $args): void {
        $this->updateVille($user);
    }

    public function preUpdate(Utilisateur $user, LifecycleEventArgs $args): void {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        $changeSet  = $unitOfWork->getEntityChangeSet($user);

        if (isset($changeSet['location'])) {
            $this->updateVille($user);
        }
    }

    private function updateVille(Utilisateur $user): void {
        $latitude  = $user->getLatitude();
        $longitude = $user->getLongitude();

        if ($latitude !== null && $longitude !== null) {
            $city = $this->geoUtils->getCityFromCoordinates($latitude, $longitude);
            if ($city) {
                $user->setVille($city);
            }
        }
    }
}
