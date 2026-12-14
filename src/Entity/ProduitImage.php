<?php

namespace App\Entity;

use App\Repository\ProduitImageRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Photo supplémentaire d'un cookie. Tant qu'un cookie n'a AUCUNE ligne ici, sa photo actuelle (Produit::$image) reste sa seule photo :
 * rien à migrer, rien ne change sur le site. Le texte alternatif est obligatoire (accessibilité).
 */
#[ORM\Entity(repositoryClass: ProduitImageRepository::class)]
#[ORM\Table(name: 'produit_image')]
class ProduitImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Choisissez le cookie concerné.')]
    private ?Produit $produit = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Choisissez une photo.')]
    private ?string $fichier = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le texte alternatif est obligatoire (il décrit la photo aux personnes qui ne la voient pas).')]
    #[Assert\Length(max: 255, maxMessage: 'Le texte alternatif ne peut pas dépasser {{ limit }} caractères.')]
    private ?string $texteAlternatif = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 999, notInRangeMessage: 'L\'ordre doit être compris entre {{ min }} et {{ max }}.')]
    private int $ordre = 0;

    #[ORM\Column(options: ['default' => false])]
    private bool $principale = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProduit(): ?Produit
    {
        return $this->produit;
    }

    public function setProduit(?Produit $produit): static
    {
        $this->produit = $produit;

        return $this;
    }

    public function getFichier(): ?string
    {
        return $this->fichier;
    }

    public function setFichier(?string $fichier): static
    {
        $this->fichier = $fichier;

        return $this;
    }

    /** Même nom que Produit::getImage() : permet de réutiliser la génération des variantes AVIF/WebP de l'administration. */
    public function getImage(): ?string
    {
        return $this->fichier;
    }

    public function setImage(?string $fichier): static
    {
        return $this->setFichier($fichier);
    }

    public function getTexteAlternatif(): ?string
    {
        return $this->texteAlternatif;
    }

    public function setTexteAlternatif(?string $texteAlternatif): static
    {
        $this->texteAlternatif = null === $texteAlternatif ? null : trim($texteAlternatif);

        return $this;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function isPrincipale(): bool
    {
        return $this->principale;
    }

    public function setPrincipale(bool $principale): static
    {
        $this->principale = $principale;

        return $this;
    }

    public function __toString(): string
    {
        return ($this->produit?->getName() ?? 'Cookie').' : '.($this->texteAlternatif ?? 'photo');
    }
}
