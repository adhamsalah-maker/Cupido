<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'signalement')]
#[ORM\Index(name: 'idx_signalement_statut', columns: ['statut'])]
#[ORM\Index(name: 'idx_signalement_type', columns: ['type_cible'])]
class Signalement
{
    public const TYPE_PROFIL       = 'PROFIL';
    public const TYPE_CONVERSATION = 'CONVERSATION';

    public const STATUT_EN_ATTENTE        = 'EN_ATTENTE';
    public const STATUT_TRAITE_BLOQUE     = 'TRAITE_BLOQUE';
    public const STATUT_TRAITE_NON_BLOQUE = 'TRAITE_NON_BLOQUE';
    public const STATUT_REJETE            = 'REJETE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_signalement', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'type_cible', length: 20)]
    #[Assert\Choice(choices: [self::TYPE_PROFIL, self::TYPE_CONVERSATION])]
    private string $typeCible;

    /**
     * Cible polymorphe : profil (id_utilisateur) ou conversation (id_conversation).
     * On stocke donc un int + un type (pas de FK DB possible ici).
     */
    #[ORM\Column(name: 'id_cible', type: Types::INTEGER)]
    private int $idCible;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_utilisateur_signalant', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $utilisateurSignalant;

    #[ORM\Column(name: 'date_signalement', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateSignalement;

    #[ORM\Column(name: 'raison', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $raison = null;

    #[ORM\Column(name: 'statut', length: 20)]
    private string $statut = self::STATUT_EN_ATTENTE;

    // Traçabilité modération (demandée par le CDC)
    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_moderateur', referencedColumnName: 'id_utilisateur', nullable: true, onDelete: 'SET NULL')]
    private ?Utilisateur $moderateur = null;

    #[ORM\Column(name: 'date_traitement', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateTraitement = null;

    #[ORM\Column(name: 'motif_decision', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $motifDecision = null;

    public function __construct(string $typeCible, int $idCible, Utilisateur $signalant, ?string $raison)
    {
        $this->typeCible = $typeCible;
        $this->idCible = $idCible;
        $this->utilisateurSignalant = $signalant;
        $this->raison = $raison;
        $this->dateSignalement = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getTypeCible(): string { return $this->typeCible; }
    public function getIdCible(): int { return $this->idCible; }
    public function getUtilisateurSignalant(): Utilisateur { return $this->utilisateurSignalant; }
    public function getDateSignalement(): \DateTimeImmutable { return $this->dateSignalement; }
    public function getRaison(): ?string { return $this->raison; }
    public function getStatut(): string { return $this->statut; }
    public function getModerateur(): ?Utilisateur { return $this->moderateur; }
    public function getDateTraitement(): ?\DateTimeImmutable { return $this->dateTraitement; }
    public function getMotifDecision(): ?string { return $this->motifDecision; }



    public function traiter(Utilisateur $moderateur, string $statut, ?string $motifDecision): void
    {
        $this->moderateur = $moderateur;
        $this->statut = $statut;
        $this->motifDecision = $motifDecision;
        $this->dateTraitement = new \DateTimeImmutable();
    }
}
