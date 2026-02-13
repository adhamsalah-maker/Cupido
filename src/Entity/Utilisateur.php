<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\ArrayCollection;

#[ORM\Entity]
#[ORM\Table(name: 'utilisateur')]
#[ORM\UniqueConstraint(name: 'uniq_utilisateur_pseudo', columns: ['pseudo'])]
#[ORM\UniqueConstraint(name: 'uniq_utilisateur_email', columns: ['email'])]
#[UniqueEntity(fields: ['pseudo'], message: 'Ce pseudo est déjà utilisé.')]
#[UniqueEntity(fields: ['email'], message: 'Cette adresse email est déjà utilisée.')]
class Utilisateur implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const ROLE_UTILISATEUR = 'UTILISATEUR';
    public const ROLE_MODERATEUR  = 'MODERATEUR';

    public const STATUT_EN_ATTENTE_DOC       = 'EN_ATTENTE_DOC';
    public const STATUT_EN_ATTENTE_VALIDATION= 'EN_ATTENTE_VALIDATION';
    public const STATUT_ACTIF                = 'ACTIF';
    public const STATUT_BLOQUE               = 'BLOQUE';
    public const STATUT_SUPPRIME             = 'SUPPRIME';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_utilisateur', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'pseudo', length: 30, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    private string $pseudo;

    #[ORM\Column(name: 'email', length: 50, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 50)]
    private string $email;

    #[ORM\Column(name: 'mot_de_passe', length: 255)]
    private string $motDePasse;

    #[ORM\Column(name: 'age', type: Types::INTEGER)]
    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(18)]
    private int $age;

    #[ORM\Column(name: 'genre', length: 10, nullable: true)]
    #[Assert\Length(max: 10)]
    private ?string $genre = null;

    #[ORM\Column(name: 'ville', length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $ville = null;

    #[ORM\Column(name: 'quartier', length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $quartier = null;

    #[ORM\Column(name: 'description', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $description = null;

    /**
     * Dictionnaire : "photos : Liste de fichiers"
     * En base : on stocke une liste de chemins/URLs (JSON).
     */
    #[ORM\Column(name: 'photos', type: Types::JSON, nullable: true)]
    private ?array $photos = null;

    #[ORM\Column(name: 'date_creation_compte', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateCreationCompte;


    #[ORM\Column(
        name: 'niveau_visibilite',
        length: 30,
        options: ['default' => 'TOUT_LE_MONDE']
    )]
    private string $niveauVisibilite = 'TOUT_LE_MONDE';





    #[ORM\Column(name: 'role', length: 20)]
    #[Assert\Choice(choices: [self::ROLE_UTILISATEUR, self::ROLE_MODERATEUR])]
    private string $roleMetier = self::ROLE_UTILISATEUR;

    #[ORM\Column(name: 'statut_compte', length: 30)]
    #[Assert\Choice(choices: [
        self::STATUT_EN_ATTENTE_DOC,
        self::STATUT_EN_ATTENTE_VALIDATION,
        self::STATUT_ACTIF,
        self::STATUT_BLOQUE,
        self::STATUT_SUPPRIME,
    ])]
    private string $statutCompte = self::STATUT_EN_ATTENTE_DOC;

    #[ORM\OneToOne(mappedBy: 'utilisateur', targetEntity: ParametresUtilisateur::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private ?ParametresUtilisateur $parametres = null;

    #[ORM\OneToMany(mappedBy: 'utilisateur', targetEntity: UtilisateurCentreInteret::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $utilisateurCentresInteret;


    public function __construct()
    {
        $this->dateCreationCompte = new \DateTimeImmutable();
        $this->utilisateurCentresInteret = new ArrayCollection();

    }

    public function getId(): ?int { return $this->id; }

    public function getPseudo(): string { return $this->pseudo; }
    public function setPseudo(string $pseudo): self { $this->pseudo = $pseudo; return $this; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): self { $this->email = $email; return $this; }

    public function getAge(): int { return $this->age; }
    public function setAge(int $age): self { $this->age = $age; return $this; }

    public function getGenre(): ?string { return $this->genre; }
    public function setGenre(?string $genre): self { $this->genre = $genre; return $this; }

    public function getVille(): ?string { return $this->ville; }
    public function setVille(?string $ville): self { $this->ville = $ville; return $this; }

    public function getQuartier(): ?string { return $this->quartier; }
    public function setQuartier(?string $quartier): self { $this->quartier = $quartier; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }

    public function getPhotos(): ?array { return $this->photos; }
    public function setPhotos(?array $photos): self { $this->photos = $photos; return $this; }

    public function getDateCreationCompte(): \DateTimeImmutable { return $this->dateCreationCompte; }

    public function isStatutVisibilite(): bool { return $this->statutVisibilite; }
    public function setStatutVisibilite(bool $statutVisibilite): self { $this->statutVisibilite = $statutVisibilite; return $this; }

    public function getRoleMetier(): string { return $this->roleMetier; }
    public function setRoleMetier(string $roleMetier): self { $this->roleMetier = $roleMetier; return $this; }

    public function getStatutCompte(): string { return $this->statutCompte; }
    public function setStatutCompte(string $statutCompte): self { $this->statutCompte = $statutCompte; return $this; }

    public function getParametres(): ?ParametresUtilisateur { return $this->parametres; }
    public function setParametres(?ParametresUtilisateur $parametres): self
    {
        $this->parametres = $parametres;
        return $this;
    }

    // === Symfony Security ===
    public function getUserIdentifier(): string { return $this->email; }

    public function getRoles(): array
    {
        return $this->roleMetier === self::ROLE_MODERATEUR ? ['ROLE_MODERATEUR'] : ['ROLE_USER'];
    }

    public function eraseCredentials(): void {}

    public function getPassword(): string { return $this->motDePasse; }

    public function setMotDePasse(string $motDePasseHashe): self
    {
        $this->motDePasse = $motDePasseHashe;
        return $this;
    }

public function getUtilisateurCentresInteret(): Collection
    {
        return $this->utilisateurCentresInteret;
    }

    public function addUtilisateurCentreInteret(UtilisateurCentreInteret $centreInteret): self
    {
        if (!$this->utilisateurCentresInteret->contains($centreInteret)) {
            $this->utilisateurCentresInteret->add($centreInteret);
        }
        return $this;
    }

    public function removeUtilisateurCentreInteret(UtilisateurCentreInteret $centreInteret): self
    {
        $this->utilisateurCentresInteret->removeElement($centreInteret);
        return $this;
    }

    public const VISIBILITE_TOUT_LE_MONDE = 'TOUT_LE_MONDE';
    public const VISIBILITE_MATCHS = 'MATCHS';
    public const VISIBILITE_CORRESPONDANCE = 'CORRESPONDANCE';
    public const VISIBILITE_PERSONNE = 'PERSONNE';


}
