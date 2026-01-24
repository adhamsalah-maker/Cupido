<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(
    name: 'centre_interet',
    uniqueConstraints: [
        new ORM\UniqueConstraint(name: 'uniq_centre_interet_nom', columns: ['nom']),
    ]
)]
class CentreInteret
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_centre_interet', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'nom', length: 30, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    private string $nom;

    public function getId(): ?int { return $this->id; }

    public function getNom(): string { return $this->nom; }
    public function setNom(string $nom): self { $this->nom = $nom; return $this; }
}
