<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(
    name: 'notification',
    indexes: [
        new ORM\Index(name: 'idx_notification_user_lu_date', columns: ['id_utilisateur', 'lu', 'date_creation']),
    ]
)]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_notification', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_utilisateur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Column(name: 'type_notification', length: 30)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    private string $typeNotification;

    #[ORM\Column(name: 'contenu', length: 500)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 500)]
    private string $contenu;

    #[ORM\Column(name: 'date_creation', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(name: 'lu', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $lu = false;

    #[ORM\Column(name: 'canal', length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $canal = null;

    public function __construct(Utilisateur $utilisateur, string $typeNotification, string $contenu, ?string $canal = null)
    {
        $this->utilisateur = $utilisateur;
        $this->typeNotification = $typeNotification;
        $this->contenu = $contenu;
        $this->canal = $canal;
        $this->dateCreation = new \DateTimeImmutable();
    }
}
