<?php

namespace App\Entity;

use App\Repository\UtilisateurCentreInteretRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UtilisateurCentreInteretRepository::class)]
class UtilisateurCentreInteret
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_utilisateur = null;

    #[ORM\Column]
    private ?int $id_centre_interet = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTime $date_ajout = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdUtilisateur(): ?int
    {
        return $this->id_utilisateur;
    }

    public function setIdUtilisateur(int $id_utilisateur): static
    {
        $this->id_utilisateur = $id_utilisateur;

        return $this;
    }

    public function getIdCentreInteret(): ?int
    {
        return $this->id_centre_interet;
    }

    public function setIdCentreInteret(int $id_centre_interet): static
    {
        $this->id_centre_interet = $id_centre_interet;

        return $this;
    }

    public function getDateAjout(): ?\DateTime
    {
        return $this->date_ajout;
    }

    public function setDateAjout(?\DateTime $date_ajout): static
    {
        $this->date_ajout = $date_ajout;

        return $this;
    }
}
