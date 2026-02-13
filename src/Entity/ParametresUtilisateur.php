<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'parametres_utilisateur')]

class ParametresUtilisateur
{
    /**
     * PK = FK (1 ligne de paramètres par utilisateur).
     */
    #[ORM\Id]
    #[ORM\OneToOne(inversedBy: 'parametres', targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_utilisateur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Column(name: 'notif_messages', type: Types::BOOLEAN)]
    private bool $notifMessages = true;

    #[ORM\Column(name: 'notif_matchs', type: Types::BOOLEAN)]
    private bool $notifMatchs = true;

    #[ORM\Column(name: 'notif_profils_recommandes', type: Types::BOOLEAN)]
    private bool $notifProfilsRecommandes = true;

    #[ORM\Column(name: 'notif_email', type: Types::BOOLEAN)]
    private bool $notifEmail = false;

    #[ORM\Column(name: 'filtre_proximite', type: Types::INTEGER, nullable: true)]
    #[Assert\GreaterThanOrEqual(
        value: 0,
        message: "La distance doit être supérieure ou égale à {{ compared_value }} km."
    )]
    private ?int $filtreProximite = null;

    #[ORM\Column(name: 'filtre_age_min', type: Types::INTEGER, nullable: true)]
    #[Assert\GreaterThanOrEqual(
        value: 18,
        message: "L'âge minimum doit être supérieur ou égal à {{ compared_value }} ans."
    )]
    private ?int $filtreAgeMin = null;

    #[ORM\Column(name: 'filtre_age_max', type: Types::INTEGER, nullable: true)]
    #[Assert\GreaterThanOrEqual(
        value: 18,
        message: "L'âge maximum doit être au minimum de {{ compared_value }} ans."
    )]
    #[Assert\GreaterThanOrEqual(
        propertyPath: "filtreAgeMin",
        message: "L'âge maximum doit être supérieur ou égal à l'âge minimum."
    )]
    private ?int $filtreAgeMax = null;

    #[ORM\Column(name: 'filtre_genre', length: 10, nullable: true)]
    #[Assert\Length(max: 10)]
    private ?string $filtreGenre = null;
    #[ORM\Column(
        name: 'visibilite_profil',
        length: 30,
        options: ['default' => 'TOUT_LE_MONDE']
    )]
    private string $visibiliteProfil = 'TOUT_LE_MONDE';



    public function __construct(Utilisateur $utilisateur)
    {
        $this->utilisateur = $utilisateur;
    }

    public function getUtilisateur(): Utilisateur { return $this->utilisateur; }

    public function isNotifMessages(): bool { return $this->notifMessages; }
    public function setNotifMessages(bool $v): self { $this->notifMessages = $v; return $this; }

    public function isNotifMatchs(): bool { return $this->notifMatchs; }
    public function setNotifMatchs(bool $v): self { $this->notifMatchs = $v; return $this; }

    public function isNotifProfilsRecommandes(): bool { return $this->notifProfilsRecommandes; }
    public function setNotifProfilsRecommandes(bool $v): self { $this->notifProfilsRecommandes = $v; return $this; }

    public function isNotifEmail(): bool { return $this->notifEmail; }
    public function setNotifEmail(bool $v): self { $this->notifEmail = $v; return $this; }

    public function getFiltreProximite(): ?int { return $this->filtreProximite; }
    public function setFiltreProximite(?int $v): self { $this->filtreProximite = $v; return $this; }

    public function getFiltreAgeMin(): ?int { return $this->filtreAgeMin; }
    public function setFiltreAgeMin(?int $v): self { $this->filtreAgeMin = $v; return $this; }

    public function getFiltreAgeMax(): ?int { return $this->filtreAgeMax; }
    public function setFiltreAgeMax(?int $v): self { $this->filtreAgeMax = $v; return $this; }

    public function getFiltreGenre(): ?string { return $this->filtreGenre; }
    public function setFiltreGenre(?string $v): self { $this->filtreGenre = $v; return $this; }
    public function getVisibiliteProfil(): string
    {
        return $this->visibiliteProfil;
    }

    public function setVisibiliteProfil(string $visibiliteProfil): self
    {
        $this->visibiliteProfil = $visibiliteProfil;
        return $this;
    }

}

