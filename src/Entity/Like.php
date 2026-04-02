<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_like')]
// REGARDE ICI : J'ai changé "uniq_like_..." en "uniq_user_like_..."
#[ORM\UniqueConstraint(name: 'uniq_user_like_emetteur_cible', columns: ['id_emetteur', 'id_cible'])]
// ET ICI : J'ai changé "idx_like_..." en "idx_user_like_..."
#[ORM\Index(name: 'idx_user_like_date', columns: ['date_like'])]
#[ORM\Index(name: 'idx_user_like_emetteur', columns: ['id_emetteur'])]
#[ORM\Index(name: 'idx_user_like_cible', columns: ['id_cible'])]
class Like
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_like', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_emetteur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $emetteur;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_cible', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $cible;

    #[ORM\Column(name: 'date_like', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateLike;

    #[ORM\Column(name: 'est_match', type: Types::BOOLEAN, nullable: true)]
    private ?bool $estMatch = null;

    #[ORM\Column(length: 10, options: ['default' => 'LIKE'])]
    private string $type = 'LIKE';

    public function getType(): string { return $this->type; }
    public function setType(string $type): self { $this->type = $type; return $this; }

    public function __construct(Utilisateur $emetteur, Utilisateur $cible)
    {
        $this->emetteur = $emetteur;
        $this->cible = $cible;
        $this->dateLike = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmetteur(): Utilisateur { return $this->emetteur; }
    public function getCible(): Utilisateur { return $this->cible; }
    public function getDateLike(): \DateTimeImmutable { return $this->dateLike; }
    public function setDateLike(\DateTimeImmutable $dateLike): self { $this->dateLike = $dateLike; return $this; }
    public function getEstMatch(): ?bool { return $this->estMatch; }
    public function setEstMatch(?bool $v): self { $this->estMatch = $v; return $this; }
}
