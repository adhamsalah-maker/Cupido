<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Utilisateur;
use App\Service\MediaStorage;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class MediaExtension extends AbstractExtension
{
    public function __construct(private readonly MediaStorage $mediaStorage)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('photo_url', [$this, 'photoUrl']),
            new TwigFunction('photos_base_url', [$this, 'photosBaseUrl']),
            new TwigFunction('user_photo_url', [$this, 'userPhotoUrl']),
        ];
    }

    public function photoUrl(?string $storedPath): ?string
    {
        return $this->mediaStorage->getPublicPhotoUrl($storedPath);
    }

    public function photosBaseUrl(): string
    {
        return $this->mediaStorage->getPublicPhotoBaseUrl();
    }

    public function userPhotoUrl(Utilisateur $user): ?string
    {
        if ($user->getPhotoProfil()) {
            return $this->mediaStorage->getPublicPhotoUrl($user->getPhotoProfil());
        }

        $photos = $user->getPhotos() ?? [];

        return isset($photos[0]) ? $this->mediaStorage->getPublicPhotoUrl((string) $photos[0]) : null;
    }
}
