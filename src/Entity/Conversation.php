<?php

namespace App\Entity;

use App\Repository\ConversationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ConversationRepository::class)]
class Conversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_conversation = null;

    #[ORM\Column]
    private ?int $id_utilisateur_1 = null;

    #[ORM\Column]
    private ?int $id_utilisateur_2 = null;

    #[ORM\Column]
    private ?\DateTime $date_creation = null;

    #[ORM\Column]
    private ?bool $bloquee = null;

    #[ORM\Column(nullable: true)]
    private ?int $id_bloqueur = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdConversation(): ?int
    {
        return $this->id_conversation;
    }

    public function setIdConversation(int $id_conversation): static
    {
        $this->id_conversation = $id_conversation;

        return $this;
    }

    public function getIdUtilisateur1(): ?int
    {
        return $this->id_utilisateur_1;
    }

    public function setIdUtilisateur1(int $id_utilisateur_1): static
    {
        $this->id_utilisateur_1 = $id_utilisateur_1;

        return $this;
    }

    public function getIdUtilisateur2(): ?int
    {
        return $this->id_utilisateur_2;
    }

    public function setIdUtilisateur2(int $id_utilisateur_2): static
    {
        $this->id_utilisateur_2 = $id_utilisateur_2;

        return $this;
    }

    public function getDateCreation(): ?\DateTime
    {
        return $this->date_creation;
    }

    public function setDateCreation(\DateTime $date_creation): static
    {
        $this->date_creation = $date_creation;

        return $this;
    }

    public function isBloquee(): ?bool
    {
        return $this->bloquee;
    }

    public function setBloquee(bool $bloquee): static
    {
        $this->bloquee = $bloquee;

        return $this;
    }

    public function getIdBloqueur(): ?int
    {
        return $this->id_bloqueur;
    }

    public function setIdBloqueur(?int $id_bloqueur): static
    {
        $this->id_bloqueur = $id_bloqueur;

        return $this;
    }
}
