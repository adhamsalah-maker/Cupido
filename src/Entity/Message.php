<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'message')]
#[ORM\Index(name: 'idx_message_conv_date', columns: ['id_conversation', 'date_envoi'])]
class Message
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_message', type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Conversation::class)]
    #[ORM\JoinColumn(name: 'id_conversation', referencedColumnName: 'id_conversation', nullable: false, onDelete: 'CASCADE')]
    private Conversation $conversation;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_auteur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $auteur;

    #[ORM\Column(name: 'contenu', length: 1000)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 1000)]
    private string $contenu;

    #[ORM\Column(name: 'date_envoi', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $dateEnvoi;

    #[ORM\Column(name: 'lu', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $lu = false;

    #[ORM\Column(name: 'date_lecture', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateLecture = null;

    #[ORM\Column(name: 'flou', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $flou = false;

    public function __construct(Conversation $conversation, Utilisateur $auteur, string $contenu)
    {
        $this->conversation = $conversation;
        $this->auteur = $auteur;
        $this->contenu = $contenu;
        $this->dateEnvoi = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function isLu(): bool { return $this->lu; }

    public function marquerCommeLu(): void
    {
        $this->lu = true;
        $this->dateLecture = new \DateTimeImmutable();
    }

    public function getContenu(): string {
        return $this->contenu;
    }
    public function getDateEnvoi(): \DateTimeImmutable {
        return $this->dateEnvoi;
    }

    public function getConversation(): Conversation { return $this->conversation; }
    public function getAuteur(): Utilisateur { return $this->auteur; }

    public function isFlou(): bool
    {
        return $this->flou;
    }

    public function rendreFlou(): void
    {
        $this->flou = true;
    }

    public function rendreLisible(): void
    {
        $this->flou = false;
    }
}
