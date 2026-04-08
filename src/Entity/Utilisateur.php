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

    #[ORM\Column(name: 'prenom', length: 50, nullable: false)]
    #[Assert\Length(max: 50)]
    #[Assert\NotBlank(message: 'Veuillez completer le champ.')]
    #[Assert\Regex(
        pattern: '/^[A-Za-z-]+$/',
        message: 'Le prénom peut uniquement contenir des lettres'
    )]
    private ?string $prenom = null;

    #[ORM\Column(name: 'email', length: 50, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 50)]
    private string $email;

    #[ORM\Column(name: 'mot_de_passe', length: 255)]
    private string $motDePasse;

    #[ORM\Column(name: 'date_naissance', type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $dateNaissance = null;

    #[ORM\Column(name: 'genre', length: 10, nullable: true)]
    #[Assert\Length(max: 10)]
    private ?string $genre = null;

    #[ORM\Column(type: 'geography', nullable: true, options: ['geometry_type' => 'POINT', 'srid' => 4326])]
    private $location;

    #[ORM\Column(name: 'ville', length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    private ?string $ville = null;

    #[ORM\Column(name: 'description', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $description = null;

    // La latitude et la longitude sont utilisées par le formulaire et pour construire le point PostGIS
    // Elles ne sont PAS persistées en base en tant que colonnes distinctes
    private ?float $latitude = null;

    private ?float $longitude = null;

    /**
     * Dictionnaire : "photos : Liste de fichiers"
     * En base : on stocke une liste de chemins/URLs (JSON).
     */
    #[ORM\Column(name: 'photos', type: Types::JSON, nullable: true)]
    private ?array $photos = null;

    /**
     * Photo de profil principale (première photo par défaut)
     * Si null, on prend photos[0]
     */
    #[ORM\Column(name: 'photo_profil', length: 255, nullable: true)]
    private ?string $photoProfil = null;

    #[ORM\Column(name: 'date_creation_compte', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateCreationCompte;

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

    #[ORM\Column(name: 'force_logout_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $forceLogoutAt = null;

    #[ORM\Column(name: 'motif_blocage', length: 255, nullable: true)]
    private ?string $motifBlocage = null;

    public function __construct()
    {
        $this->dateCreationCompte = new \DateTimeImmutable();
        $this->utilisateurCentresInteret = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getPrenom(): ?string { return $this->prenom; }
    public function setPrenom(?string $prenom): self { $this->prenom = $prenom; return $this; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): self { $this->email = $email; return $this; }

    public function getDateNaissance(): ?\DateTimeImmutable { return $this->dateNaissance; }
    public function setDateNaissance(?\DateTimeImmutable $dateNaissance): self { $this->dateNaissance = $dateNaissance; return $this; }

    public function getAge(): int
    {
        if ($this->dateNaissance === null) {
            return 0;
        }
        return $this->dateNaissance->diff(new \DateTimeImmutable())->y;
    }

    public function getGenre(): ?string { return $this->genre; }
    public function setGenre(?string $genre): self { $this->genre = $genre; return $this; }

    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $description): self { $this->description = $description; return $this; }

    public function getVille(): ?string { return $this->ville; }
    public function setVille(?string $ville): self { $this->ville = $ville; return $this; }

    public function getLatitude(): ?float
    {
        if ($this->location) {
            if (is_object($this->location) && method_exists($this->location, 'getLatitude')) {
                return $this->location->getLatitude();
            }
            if (is_string($this->location) && preg_match('/POINT\((-?\d+\.?\d*) (-?\d+\.?\d*)\)/i', $this->location, $matches)) {
                 return (float)$matches[2];
            }
            if (is_array($this->location) && isset($this->location[1])) {
                return (float)$this->location[1];
            }
        }
        return null;
    }

    public function getLongitude(): ?float
    {
        if ($this->location) {
            if (is_object($this->location) && method_exists($this->location, 'getLongitude')) {
                return $this->location->getLongitude();
            }
            if (is_string($this->location) && preg_match('/POINT\((-?\d+\.?\d*) (-?\d+\.?\d*)\)/i', $this->location, $matches)) {
                return (float)$matches[1];
            }
            if (is_array($this->location) && isset($this->location[0])) {
                return (float)$this->location[0];
            }
        }

        return null;
    }

    public function getLocation() { return $this->location; }
    public function setLocation($location): self { $this->location = $location; return $this; }

    public function getPhotos(): ?array { return $this->photos; }
    public function setPhotos(?array $photos): self { $this->photos = $photos; return $this; }

    public function getPhotoProfil(): ?string { return $this->photoProfil; }
    public function setPhotoProfil(?string $photoProfil): self { $this->photoProfil = $photoProfil; return $this; }

    public function getDateCreationCompte(): \DateTimeImmutable { return $this->dateCreationCompte; }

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

    public function getForceLogoutAt(): ?\DateTimeImmutable { return $this->forceLogoutAt; }
    public function setForceLogoutAt(?\DateTimeImmutable $forceLogoutAt): self { $this->forceLogoutAt = $forceLogoutAt; return $this; }

    public function getMotifBlocage(): ?string { return $this->motifBlocage; }
    public function setMotifBlocage(?string $motifBlocage): self { $this->motifBlocage = $motifBlocage; return $this; }

    // === Symfony Security ===
    public function getUserIdentifier(): string { return $this->email; }

    public function getRoles(): array
    {
        $roles = ['ROLE_USER'];

        if ($this->roleMetier === self::ROLE_MODERATEUR) {
            $roles[] = 'ROLE_MODERATEUR';
        }

        return $roles;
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
}
