<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'document_identite')]
#[ORM\Index(name: 'idx_document_statut', columns: ['statut_verification'])]
#[ORM\Index(name: 'idx_document_user', columns: ['id_utilisateur'])]
class DocumentIdentite
{
    public const STATUT_EN_ATTENTE = 'EN_ATTENTE';
    public const STATUT_VALIDE = 'VALIDE';
    public const STATUT_REFUSE = 'REFUSE';
    public const STATUT_NOUVEAU_DOC_DEMANDE = 'NOUVEAU_DOC_DEMANDE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_document', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_utilisateur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateur;

    #[ORM\Column(name: 'type_document', length: 30)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    private string $typeDocument;

    /**
     * Dictionnaire : "photo_document : Image"
     * On stocke une référence (chemin/URL/clé objet).
     */
    #[ORM\Column(name: 'photo_document', type: Types::TEXT)]
    private string $photoDocument;

    #[ORM\Column(name: 'date_depot', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $dateDepot;

    #[ORM\Column(name: 'statut_verification', length: 20)]
    private string $statutVerification = self::STATUT_EN_ATTENTE;

    #[ORM\Column(name: 'date_verification', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $dateVerification = null;

    #[ORM\Column(name: 'commentaire_moderateur', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $commentaireModerateur = null;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_moderateur', referencedColumnName: 'id_utilisateur', nullable: true, onDelete: 'SET NULL')]
    private ?Utilisateur $moderateur = null;

    public function __construct(Utilisateur $utilisateur, string $typeDocument, string $photoDocument)
    {
        $this->utilisateur = $utilisateur;
        $this->typeDocument = $typeDocument;
        $this->photoDocument = $photoDocument;
        $this->dateDepot = new DateTimeImmutable();
    }

    public function decider(Utilisateur $moderateur, string $statut, ?string $commentaire = null): void
    {
        $this->moderateur = $moderateur;
        $this->statutVerification = $statut;
        $this->commentaireModerateur = $commentaire;
        $this->dateVerification = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPhotoDocument(): string
    {
        return $this->photoDocument;
    }

    public function getUtilisateur(): Utilisateur
    {
        return $this->utilisateur;
    }

    public function getTypeDocument(): string
    {
        return $this->typeDocument;
    }

    public function getDateDepot(): \DateTimeImmutable
    {
        return $this->dateDepot;
    }

    public function getStatutVerification(): string
    {
        return $this->statutVerification;
    }
}
