<?php

namespace App\Entity;

use App\Repository\SignalementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SignalementRepository::class)]
class Signalement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_signalement = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $type_cible = null;

    #[ORM\Column]
    private ?int $id_cible = null;

    #[ORM\Column]
    private ?int $id_utilisateur_signalant = null;

    #[ORM\Column]
    private ?\DateTime $date_signalement = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $raison = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $statut = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdSignalement(): ?int
    {
        return $this->id_signalement;
    }

    public function setIdSignalement(int $id_signalement): static
    {
        $this->id_signalement = $id_signalement;

        return $this;
    }

    public function getTypeCible(): ?string
    {
        return $this->type_cible;
    }

    public function setTypeCible(string $type_cible): static
    {
        $this->type_cible = $type_cible;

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

    public function getIdUtilisateurSignalant(): ?int
    {
        return $this->id_utilisateur_signalant;
    }

    public function setIdUtilisateurSignalant(int $id_utilisateur_signalant): static
    {
        $this->id_utilisateur_signalant = $id_utilisateur_signalant;

        return $this;
    }

    public function getDateSignalement(): ?\DateTime
    {
        return $this->date_signalement;
    }

    public function setDateSignalement(\DateTime $date_signalement): static
    {
        $this->date_signalement = $date_signalement;

        return $this;
    }

    public function getRaison(): ?string
    {
        return $this->raison;
    }

    public function setRaison(?string $raison): static
    {
        $this->raison = $raison;

        return $this;
    }

    public function getStatut(): ?string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }
}
