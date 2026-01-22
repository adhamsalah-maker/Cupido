<?php

namespace App\Entity;

use App\Repository\CentreInteretRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CentreInteretRepository::class)]
class CentreInteret
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_centre_interet = null;

    #[ORM\Column(length: 255)]
    private ?string $nom = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }
}
