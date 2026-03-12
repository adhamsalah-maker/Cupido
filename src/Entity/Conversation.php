<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'conversation')]
#[ORM\UniqueConstraint(name: 'uniq_conversation_pair', columns: ['id_utilisateur_1', 'id_utilisateur_2'])]
#[ORM\Index(name: 'idx_conversation_users', columns: ['id_utilisateur_1', 'id_utilisateur_2'])]
class Conversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_conversation', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_utilisateur_1', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur1;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_utilisateur_2', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur2;

    #[ORM\Column(name: 'date_creation', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateCreation;

    #[ORM\Column(name: 'bloquee', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $bloquee = false;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_bloqueur', referencedColumnName: 'id_utilisateur', nullable: true, onDelete: 'SET NULL')]
    private ?Utilisateur $bloqueur = null;

    public function __construct(Utilisateur $utilisateur1, Utilisateur $utilisateur2)
    {
        $this->utilisateur1 = $utilisateur1;
        $this->utilisateur2 = $utilisateur2;
        $this->dateCreation = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUtilisateur1(): Utilisateur { return $this->utilisateur1; }
    public function getUtilisateur2(): Utilisateur { return $this->utilisateur2; }

    public function isBloquee(): bool { return $this->bloquee; }
    public function getBloqueur(): ?Utilisateur { return $this->bloqueur; }
    public function getDateCreation(): \DateTimeImmutable { return $this->dateCreation; }

    public function bloquer(Utilisateur $bloqueur): void
    {
        $this->bloquee = true;
        $this->bloqueur = $bloqueur;
    }

    public function debloquer(): void
    {
        $this->bloquee = false;
        $this->bloqueur = null;
    }

    public function estParticipant(Utilisateur $utilisateur): bool {
        return $this->getUtilisateur1() === $utilisateur || $this->getUtilisateur2() === $utilisateur;
    }
}
