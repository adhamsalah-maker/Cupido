<?php

namespace App\Entity;

use App\Repository\DocumentIdentiteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DocumentIdentiteRepository::class)]
class DocumentIdentite
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $id_document = null;

    #[ORM\Column(length: 255)]
    private ?string $type_document = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $url_document = null;

    #[ORM\Column]
    private ?\DateTime $date_depot = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $statut_verification = null;

    #[ORM\Column]
    private ?\DateTime $date_verification = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire_moderateur = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdDocument(): ?int
    {
        return $this->id_document;
    }

    public function setIdDocument(int $id_document): static
    {
        $this->id_document = $id_document;

        return $this;
    }

    public function getTypeDocument(): ?string
    {
        return $this->type_document;
    }

    public function setTypeDocument(string $type_document): static
    {
        $this->type_document = $type_document;

        return $this;
    }

    public function getUrlDocument(): ?string
    {
        return $this->url_document;
    }

    public function setUrlDocument(string $url_document): static
    {
        $this->url_document = $url_document;

        return $this;
    }

    public function getDateDepot(): ?\DateTime
    {
        return $this->date_depot;
    }

    public function setDateDepot(\DateTime $date_depot): static
    {
        $this->date_depot = $date_depot;

        return $this;
    }

    public function getStatutVerification(): ?string
    {
        return $this->statut_verification;
    }

    public function setStatutVerification(string $statut_verification): static
    {
        $this->statut_verification = $statut_verification;

        return $this;
    }

    public function getDateVerification(): ?\DateTime
    {
        return $this->date_verification;
    }

    public function setDateVerification(\DateTime $date_verification): static
    {
        $this->date_verification = $date_verification;

        return $this;
    }

    public function getCommentaireModerateur(): ?string
    {
        return $this->commentaire_moderateur;
    }

    public function setCommentaireModerateur(?string $commentaire_moderateur): static
    {
        $this->commentaire_moderateur = $commentaire_moderateur;

        return $this;
    }
}
