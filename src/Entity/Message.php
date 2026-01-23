<?php

namespace App\Entity;

use App\Repository\MessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MessageRepository::class)]
class Message
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_message = null;

    #[ORM\Column]
    private ?int $id_conversation = null;

    #[ORM\Column]
    private ?int $id_auteur = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $contenu = null;

    #[ORM\Column]
    private ?\DateTime $date_envoi = null;

    #[ORM\Column]
    private ?bool $lu = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTime $date_lecture = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdMessage(): ?int
    {
        return $this->id_message;
    }

    public function setIdMessage(int $id_message): static
    {
        $this->id_message = $id_message;

        return $this;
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

    public function getIdAuteur(): ?int
    {
        return $this->id_auteur;
    }

    public function setIdAuteur(int $id_auteur): static
    {
        $this->id_auteur = $id_auteur;

        return $this;
    }

    public function getContenu(): ?string
    {
        return $this->contenu;
    }

    public function setContenu(string $contenu): static
    {
        $this->contenu = $contenu;

        return $this;
    }

    public function getDateEnvoi(): ?\DateTime
    {
        return $this->date_envoi;
    }

    public function setDateEnvoi(\DateTime $date_envoi): static
    {
        $this->date_envoi = $date_envoi;

        return $this;
    }

    public function isLu(): ?bool
    {
        return $this->lu;
    }

    public function setLu(bool $lu): static
    {
        $this->lu = $lu;

        return $this;
    }

    public function getDateLecture(): ?\DateTime
    {
        return $this->date_lecture;
    }

    public function setDateLecture(?\DateTime $date_lecture): static
    {
        $this->date_lecture = $date_lecture;

        return $this;
    }
}
