<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(
    name: 'document_identite_acces',
    indexes: [
        new ORM\Index(name: 'idx_doc_acces_document_date', columns: ['id_document', 'acces_le']),
        new ORM\Index(name: 'idx_doc_acces_moderateur', columns: ['id_moderateur']),
    ]
)]
class DocumentIdentiteAcces
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'id_acces', type: Types::BIGINT)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: DocumentIdentite::class)]
    #[ORM\JoinColumn(name: 'id_document', referencedColumnName: 'id_document', nullable: false, onDelete: 'CASCADE')]
    private DocumentIdentite $document;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'id_moderateur', referencedColumnName: 'id_utilisateur', nullable: false, onDelete: 'CASCADE')]
    private Utilisateur $moderateur;

    #[ORM\Column(name: 'acces_le', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $accesLe;

    public function __construct(DocumentIdentite $document, Utilisateur $moderateur)
    {
        $this->document = $document;
        $this->moderateur = $moderateur;
        $this->accesLe = new \DateTimeImmutable();
    }
}
