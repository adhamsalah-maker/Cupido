<?php

namespace App\Entity;

use App\Repository\LikeRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LikeRepository::class)]
#[ORM\Table(name: '`like`')]
class Like
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_like = null;

    #[ORM\Column]
    private ?int $id_emetteur = null;

    #[ORM\Column]
    private ?int $id_cible = null;

    #[ORM\Column]
    private ?\DateTime $date_like = null;

    #[ORM\Column(nullable: true)]
    private ?bool $est_match = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdLike(): ?int
    {
        return $this->id_like;
    }

    public function setIdLike(int $id_like): static
    {
        $this->id_like = $id_like;

        return $this;
    }

    public function getIdEmetteur(): ?int
    {
        return $this->id_emetteur;
    }

    public function setIdEmetteur(int $id_emetteur): static
    {
        $this->id_emetteur = $id_emetteur;

        return $this;
    }

    public function getIdCible(): ?int
    {
        return $this->id_cible;
    }

    public function setIdCible(int $id_cible): static
    {
        $this->id_cible = $id_cible;

        return $this;
    }

    public function getDateLike(): ?\DateTime
    {
        return $this->date_like;
    }

    public function setDateLike(\DateTime $date_like): static
    {
        $this->date_like = $date_like;

        return $this;
    }

    public function isEstMatch(): ?bool
    {
        return $this->est_match;
    }

    public function setEstMatch(?bool $est_match): static
    {
        $this->est_match = $est_match;

        return $this;
    }
}
