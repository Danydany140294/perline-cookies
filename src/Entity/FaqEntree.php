<?php

namespace App\Entity;

use App\Repository\FaqEntreeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Une question / réponse de la FAQ, saisie dans l'administration. La table démarre VIDE : aucun texte n'est inventé.
 * Une entrée n'est affichée sur le site que si elle est « publiée » ; « relue par la pâtissière » est un simple repère pour l'administrateur.
 */
#[ORM\Entity(repositoryClass: FaqEntreeRepository::class)]
#[ORM\Table(name: 'faq_entree')]
class FaqEntree
{
    /** clé => libellé (l'ordre de cette liste est l'ordre d'affichage des rubriques) */
    public const RUBRIQUES = [
        'livraison' => 'Livraison',
        'conservation' => 'Conservation',
        'allergenes' => 'Allergènes',
        'commandes' => 'Commandes',
        'paiement' => 'Paiement',
        'autre' => 'Autre',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(choices: ['livraison', 'conservation', 'allergenes', 'commandes', 'paiement', 'autre'], message: 'Choisissez une rubrique de la liste.')]
    private string $rubrique = 'autre';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'La question est obligatoire.')]
    #[Assert\Length(max: 255, maxMessage: 'La question ne peut pas dépasser {{ limit }} caractères.')]
    private string $question = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'La réponse est obligatoire.')]
    #[Assert\Length(max: 5000, maxMessage: 'La réponse ne peut pas dépasser {{ limit }} caractères.')]
    private string $reponse = '';

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 9999, notInRangeMessage: 'L\'ordre doit être compris entre {{ min }} et {{ max }}.')]
    private int $ordre = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $publiee = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $relueParLaPatissiere = false;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $dateModification;

    public function __construct()
    {
        $this->dateModification = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRubrique(): string
    {
        return $this->rubrique;
    }

    public function setRubrique(?string $rubrique): static
    {
        $this->rubrique = $rubrique ?? 'autre';
        $this->toucher();

        return $this;
    }

    public function getLibelleRubrique(): string
    {
        return self::RUBRIQUES[$this->rubrique] ?? self::RUBRIQUES['autre'];
    }

    public function getQuestion(): string
    {
        return $this->question;
    }

    public function setQuestion(?string $question): static
    {
        $this->question = trim((string) $question);
        $this->toucher();

        return $this;
    }

    public function getReponse(): string
    {
        return $this->reponse;
    }

    public function setReponse(?string $reponse): static
    {
        $this->reponse = trim((string) $reponse);
        $this->toucher();

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;
        $this->toucher();

        return $this;
    }

    public function isPubliee(): bool
    {
        return $this->publiee;
    }

    public function setPubliee(bool $publiee): static
    {
        $this->publiee = $publiee;
        $this->toucher();

        return $this;
    }

    public function isRelueParLaPatissiere(): bool
    {
        return $this->relueParLaPatissiere;
    }

    public function setRelueParLaPatissiere(bool $relue): static
    {
        $this->relueParLaPatissiere = $relue;
        $this->toucher();

        return $this;
    }

    public function getDateModification(): \DateTimeInterface
    {
        return $this->dateModification;
    }

    public function __toString(): string
    {
        return $this->question;
    }

    private function toucher(): void
    {
        $this->dateModification = new \DateTime();
    }
}
