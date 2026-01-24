<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(
    name: 'utilisateur_centre_interet',
    uniqueConstraints: [
        new ORM\UniqueConstraint(name: 'uniq_uci', columns: ['id_utilisateur', 'id_centre_interet']),
    ],
    indexes: [
        new ORM\Index(name: 'idx_uci_utilisateur', columns: ['id_utilisateur']),
        new ORM\Index(name: 'idx_uci_centre', columns: ['id_centre_interet']),
    ]
)]
class UtilisateurCentreInteret
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_utilisateur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: CentreInteret::class)]
    #[ORM\JoinColumn(name: 'id_centre_interet', referencedColumnName: 'id_centre_interet', nullable: false, onDelete: 'CASCADE')]
    private CentreInteret $centreInteret;

    #[ORM\Column(name: 'date_ajout', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateAjout = null;

    public function __construct(Utilisateur $utilisateur, CentreInteret $centreInteret)
    {
        $this->utilisateur = $utilisateur;
        $this->centreInteret = $centreInteret;
        $this->dateAjout = new \DateTimeImmutable();
    }

    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }
    public function getCentreInteret(): CentreInteret { return $this->centreInteret; }
    public function getDateAjout(): ?\DateTimeImmutable { return $this->dateAjout; }
}
