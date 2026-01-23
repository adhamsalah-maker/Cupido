<?php

namespace App\Entity;

use App\Repository\ParametresUtilisateurRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ParametresUtilisateurRepository::class)]
class ParametresUtilisateur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_utilisateur = null;

    #[ORM\Column]
    private ?bool $notif_messages = null;

    #[ORM\Column]
    private ?bool $notif_matchs = null;

    #[ORM\Column]
    private ?bool $notif_profils_recommandes = null;

    #[ORM\Column]
    private ?bool $notif_email = null;

    #[ORM\Column(nullable: true)]
    private ?int $filtre_proximite = null;

    #[ORM\Column(nullable: true)]
    private ?int $filtre_age_min = null;

    #[ORM\Column(nullable: true)]
    private ?int $filtre_age_max = null;

    #[ORM\Column(nullable: true)]
    private ?int $filtre_genre = null;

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

    public function isNotifMessages(): ?bool
    {
        return $this->notif_messages;
    }

    public function setNotifMessages(bool $notif_messages): static
    {
        $this->notif_messages = $notif_messages;

        return $this;
    }

    public function isNotifMatchs(): ?bool
    {
        return $this->notif_matchs;
    }

    public function setNotifMatchs(bool $notif_matchs): static
    {
        $this->notif_matchs = $notif_matchs;

        return $this;
    }

    public function isNotifProfilsRecommandes(): ?bool
    {
        return $this->notif_profils_recommandes;
    }

    public function setNotifProfilsRecommandes(bool $notif_profils_recommandes): static
    {
        $this->notif_profils_recommandes = $notif_profils_recommandes;

        return $this;
    }

    public function isNotifEmail(): ?bool
    {
        return $this->notif_email;
    }

    public function setNotifEmail(bool $notif_email): static
    {
        $this->notif_email = $notif_email;

        return $this;
    }

    public function getFiltreProximite(): ?int
    {
        return $this->filtre_proximite;
    }

    public function setFiltreProximite(?int $filtre_proximite): static
    {
        $this->filtre_proximite = $filtre_proximite;

        return $this;
    }

    public function getFiltreAgeMin(): ?int
    {
        return $this->filtre_age_min;
    }

    public function setFiltreAgeMin(?int $filtre_age_min): static
    {
        $this->filtre_age_min = $filtre_age_min;

        return $this;
    }

    public function getFiltreAgeMax(): ?int
    {
        return $this->filtre_age_max;
    }

    public function setFiltreAgeMax(?int $filtre_age_max): static
    {
        $this->filtre_age_max = $filtre_age_max;

        return $this;
    }

    public function getFiltreGenre(): ?int
    {
        return $this->filtre_genre;
    }

    public function setFiltreGenre(?int $filtre_genre): static
    {
        $this->filtre_genre = $filtre_genre;

        return $this;
    }
}
