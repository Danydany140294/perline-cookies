<?php

namespace App\Entity;

use App\Repository\TuileAccueilRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Personnalisation d'une tuile de la mosaïque de l'accueil. Une seule ligne par RÔLE. La table démarre VIDE : tant qu'une tuile
 * n'a pas de ligne, ou qu'un champ est vide, les valeurs par défaut du rôle s'appliquent (rien n'est inventé ni obligatoire).
 * Chaque tuile peut recevoir une photo OU une courte vidéo (muette, en boucle, moins de 1 Mo) avec une image fixe en attendant.
 */
#[ORM\Entity(repositoryClass: TuileAccueilRepository::class)]
#[ORM\Table(name: 'tuile_accueil')]
#[UniqueEntity(fields: ['role'], message: 'Ce rôle de tuile est déjà personnalisé : modifiez la ligne existante.')]
class TuileAccueil
{
    /** rôle => libellé : le rôle fixe la forme de la tuile et la source de ses données (cookie vedette, nombre de saveurs…) */
    public const ROLES = [
        'titre' => 'Grande tuile titre',
        'vedette' => 'Cookie vedette',
        'nouveaute' => 'Nouveauté (affichée seulement s\'il existe une vraie nouveauté)',
        'boxes' => 'Nos boxes',
        'livraison' => 'Livraison offerte',
        'saveurs' => 'Nombre de saveurs',
        'artisan' => 'Fabrication artisanale',
        'info' => 'Information (allergènes)',
    ];

    /** valeur => libellé : pages internes uniquement (jamais d'adresse libre vers l'extérieur) */
    public const LIENS = ['cookies' => 'Nos cookies', 'boxes' => 'Nos boxes', 'faq' => 'Questions fréquentes', 'contact' => 'Contactez-nous'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\Choice(choices: ['titre', 'vedette', 'nouveaute', 'boxes', 'livraison', 'saveurs', 'artisan', 'info'], message: 'Choisissez un rôle de la liste.')]
    private string $role = 'info';

    #[ORM\Column(options: ['default' => 0])]
    #[Assert\Range(min: 0, max: 99, notInRangeMessage: 'L\'ordre doit être compris entre {{ min }} et {{ max }}.')]
    private int $ordre = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $titre = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $texte = null;

    #[ORM\Column(length: 60, nullable: true)]
    #[Assert\Length(max: 60)]
    private ?string $libelleBouton = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: ['cookies', 'boxes', 'faq', 'contact'], message: 'Choisissez une page de la liste.')]
    private ?string $lien = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $image = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $imageAlt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $video = null;

    #[ORM\Column(options: ['default' => 50])]
    #[Assert\Range(min: 0, max: 100, notInRangeMessage: 'Le point central doit être compris entre {{ min }} et {{ max }} %.')]
    private int $pointX = 50;

    #[ORM\Column(options: ['default' => 50])]
    #[Assert\Range(min: 0, max: 100, notInRangeMessage: 'Le point central doit être compris entre {{ min }} et {{ max }} %.')]
    private int $pointY = 50;

    /** Cookie choisi (rôle « vedette » seulement) ; vide = le premier cookie disponible en stock. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Produit $produit = null;

    #[Assert\Callback]
    public function valider(ExecutionContextInterface $context): void
    {
        if (null !== $this->image && (null === $this->imageAlt || '' === $this->imageAlt)) {
            $context->buildViolation('Le texte alternatif est obligatoire quand une image est envoyée.')->atPath('imageAlt')->addViolation();
        }
        if (null !== $this->video && null === $this->image) {
            $context->buildViolation('Envoyez aussi une image : elle s\'affiche en attendant la vidéo (et si les animations sont réduites).')->atPath('image')->addViolation();
        }
        if (null !== $this->produit && 'vedette' !== $this->role) {
            $context->buildViolation('Un cookie ne se choisit que pour la tuile « Cookie vedette ».')->atPath('produit')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(?string $role): static
    {
        $this->role = $role ?? 'info';

        return $this;
    }

    public function getLibelleRole(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    public function getOrdre(): int
    {
        return $this->ordre;
    }

    public function setOrdre(?int $ordre): static
    {
        $this->ordre = $ordre ?? 0;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(?string $titre): static
    {
        $this->titre = self::vide($titre);

        return $this;
    }

    public function getTexte(): ?string
    {
        return $this->texte;
    }

    public function setTexte(?string $texte): static
    {
        $this->texte = self::vide($texte);

        return $this;
    }

    public function getLibelleBouton(): ?string
    {
        return $this->libelleBouton;
    }

    public function setLibelleBouton(?string $libelle): static
    {
        $this->libelleBouton = self::vide($libelle);

        return $this;
    }

    public function getLien(): ?string
    {
        return $this->lien;
    }

    public function setLien(?string $lien): static
    {
        $this->lien = self::vide($lien);

        return $this;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function setImage(?string $image): static
    {
        $this->image = self::vide($image);

        return $this;
    }

    public function getImageAlt(): ?string
    {
        return $this->imageAlt;
    }

    public function setImageAlt(?string $alt): static
    {
        $this->imageAlt = self::vide($alt);

        return $this;
    }

    public function getVideo(): ?string
    {
        return $this->video;
    }

    public function setVideo(?string $video): static
    {
        $this->video = self::vide($video);

        return $this;
    }

    public function getPointX(): int
    {
        return $this->pointX;
    }

    public function setPointX(?int $x): static
    {
        $this->pointX = $x ?? 50;

        return $this;
    }

    public function getPointY(): int
    {
        return $this->pointY;
    }

    public function setPointY(?int $y): static
    {
        $this->pointY = $y ?? 50;

        return $this;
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

    public function __toString(): string
    {
        return $this->getLibelleRole();
    }

    private static function vide(?string $texte): ?string
    {
        $texte = null === $texte ? null : trim($texte);

        return '' === $texte ? null : $texte;
    }
}
