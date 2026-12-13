<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'There is already an account with this email')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    // ⭐ INFORMATIONS PERSONNELLES

    #[ORM\Column(length: 255)]
    private ?string $nom = null;

    #[ORM\Column(length: 255)]
    private ?string $prenom = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $telephone = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $avatar = null;

    #[ORM\Column(type: 'date', nullable: true)]
    private ?\DateTimeInterface $dateNaissance = null;

    // ⭐ FIDÉLITÉ & DATES

    #[ORM\Column(options: ['default' => 0])]
    private int $pointsFidelite = 0;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $dateInscription = null;

    // ⭐ STRIPE (pour les paiements)

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeCustomerId = null;

    // ⭐ RELATIONS

    /**
     * @var Collection<int, Commande>
     */
    #[ORM\OneToMany(targetEntity: Commande::class, mappedBy: 'user', cascade: ['persist'])]
    #[ORM\OrderBy(['dateCommande' => 'DESC'])]
    private Collection $commandes;

    /**
     * @var Collection<int, Adresse>
     */
    #[ORM\OneToMany(targetEntity: Adresse::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $adresses;

    /**
     * @var Collection<int, Avis>
     */
    #[ORM\OneToMany(targetEntity: Avis::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $avis;

    /**
     * @var Collection<int, Produit>
     */
    #[ORM\ManyToMany(targetEntity: Produit::class, inversedBy: 'utilisateursFavoris')]
    #[ORM\JoinTable(name: 'user_favoris')]
    private Collection $favoris;

    /** Adresse e-mail confirmée (les comptes antÃ©rieurs Ã  la confirmation par e-mail sont considérés comme confirmés ; un nouveau compte doit la confirmer par e-mail). */
    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $emailVerifie = true;

    /** Date de suppression du compte par anonymisation (les commandes et factures sont conservées 10 ans, sans lien avec une personne identifiable). */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $anonymiseLe = null;

    /** Nouvelle adresse demandée, pas encore confirmée par le lien envoyé à cette adresse. */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $emailEnAttente = null;

    public function __construct()
    {
        $this->commandes = new ArrayCollection();
        $this->adresses = new ArrayCollection();
        $this->avis = new ArrayCollection();
        $this->favoris = new ArrayCollection();
        $this->dateInscription = new \DateTime();
        $this->pointsFidelite = 0;
    }

    // ========================================
    // GETTERS & SETTERS BASIQUES
    // ========================================

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void
    {
        // clear temporary sensitive data if any
    }

    // ========================================
    // INFORMATIONS PERSONNELLES
    // ========================================

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function getAvatar(): ?string
    {
        return $this->avatar;
    }

    public function setAvatar(?string $avatar): static
    {
        $this->avatar = $avatar;

        return $this;
    }

    public function getDateNaissance(): ?\DateTimeInterface
    {
        return $this->dateNaissance;
    }

    public function setDateNaissance(?\DateTimeInterface $dateNaissance): static
    {
        $this->dateNaissance = $dateNaissance;

        return $this;
    }

    /**
     * Retourne l'âge de l'utilisateur.
     */
    public function getAge(): ?int
    {
        if (!$this->dateNaissance) {
            return null;
        }

        $now = new \DateTime();

        return $now->diff($this->dateNaissance)->y;
    }

    // ========================================
    // FIDÉLITÉ & DATES
    // ========================================

    public function getPointsFidelite(): int
    {
        return $this->pointsFidelite;
    }

    public function setPointsFidelite(int $pointsFidelite): static
    {
        $this->pointsFidelite = $pointsFidelite;

        return $this;
    }

    public function ajouterPoints(int $points): static
    {
        $this->pointsFidelite += $points;

        return $this;
    }

    public function retirerPoints(int $points): static
    {
        $this->pointsFidelite = max(0, $this->pointsFidelite - $points);

        return $this;
    }

    public function getDateInscription(): ?\DateTimeInterface
    {
        return $this->dateInscription;
    }

    public function setDateInscription(\DateTimeInterface $dateInscription): static
    {
        $this->dateInscription = $dateInscription;

        return $this;
    }

    /**
     * Retourne le nombre de jours depuis l'inscription.
     */
    public function getJoursDepuisInscription(): int
    {
        $now = new \DateTime();

        return $now->diff($this->dateInscription)->days;
    }

    // ========================================
    // STRIPE
    // ========================================

    public function getStripeCustomerId(): ?string
    {
        return $this->stripeCustomerId;
    }

    public function setStripeCustomerId(?string $stripeCustomerId): static
    {
        $this->stripeCustomerId = $stripeCustomerId;

        return $this;
    }

    // ========================================
    // RELATIONS - COMMANDES
    // ========================================

    /**
     * @return Collection<int, Commande>
     */
    public function getCommandes(): Collection
    {
        return $this->commandes;
    }

    public function addCommande(Commande $commande): static
    {
        if (!$this->commandes->contains($commande)) {
            $this->commandes->add($commande);
            $commande->setUser($this);
        }

        return $this;
    }

    public function removeCommande(Commande $commande): static
    {
        if ($this->commandes->removeElement($commande)) {
            if ($commande->getUser() === $this) {
                $commande->setUser(null);
            }
        }

        return $this;
    }

    /**
     * Récupère la dernière commande de l'utilisateur.
     */
    public function getDerniereCommande(): ?Commande
    {
        if ($this->commandes->isEmpty()) {
            return null;
        }

        return $this->commandes->first() ?: null;
    }

    /**
     * Retourne le nombre total de commandes.
     */
    public function getNombreCommandes(): int
    {
        return $this->commandes->count();
    }

    /**
     * Retourne le montant total dépensé.
     */
    public function getMontantTotalDepense(): float
    {
        $total = 0;
        foreach ($this->commandes as $commande) {
            $total += $commande->getTotalTTC();
        }

        return $total;
    }

    // ========================================
    // RELATIONS - ADRESSES
    // ========================================

    /**
     * @return Collection<int, Adresse>
     */
    public function getAdresses(): Collection
    {
        return $this->adresses;
    }

    public function addAdresse(Adresse $adresse): static
    {
        if (!$this->adresses->contains($adresse)) {
            $this->adresses->add($adresse);
            $adresse->setUser($this);
        }

        return $this;
    }

    public function removeAdresse(Adresse $adresse): static
    {
        if ($this->adresses->removeElement($adresse)) {
            if ($adresse->getUser() === $this) {
                $adresse->setUser(null);
            }
        }

        return $this;
    }

    /**
     * Retourne l'adresse par défaut de l'utilisateur.
     */
    public function getAdresseParDefaut(): ?Adresse
    {
        foreach ($this->adresses as $adresse) {
            if ($adresse->isParDefaut()) {
                return $adresse;
            }
        }

        return $this->adresses->first() ?: null;
    }

    /**
     * Retourne le nombre d'adresses enregistrées.
     */
    public function getNombreAdresses(): int
    {
        return $this->adresses->count();
    }

    // ========================================
    // RELATIONS - AVIS
    // ========================================

    /**
     * @return Collection<int, Avis>
     */
    public function getAvis(): Collection
    {
        return $this->avis;
    }

    public function addAvi(Avis $avi): static
    {
        if (!$this->avis->contains($avi)) {
            $this->avis->add($avi);
            $avi->setUser($this);
        }

        return $this;
    }

    public function removeAvi(Avis $avi): static
    {
        if ($this->avis->removeElement($avi)) {
            if ($avi->getUser() === $this) {
                $avi->setUser(null);
            }
        }

        return $this;
    }

    // ========================================
    // RELATIONS - FAVORIS
    // ========================================

    /**
     * @return Collection<int, Produit>
     */
    public function getFavoris(): Collection
    {
        return $this->favoris;
    }

    public function addFavori(Produit $favori): static
    {
        if (!$this->favoris->contains($favori)) {
            $this->favoris->add($favori);
        }

        return $this;
    }

    public function removeFavori(Produit $favori): static
    {
        $this->favoris->removeElement($favori);

        return $this;
    }

    public function isFavori(Produit $produit): bool
    {
        return $this->favoris->contains($produit);
    }

    // ========================================
    // MÉTHODES UTILITAIRES
    // ========================================

    /**
     * Retourne le nom complet de l'utilisateur.
     */
    public function getNomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /**
     * Retourne les initiales de l'utilisateur.
     */
    public function getInitiales(): string
    {
        $prenom = $this->prenom ? substr($this->prenom, 0, 1) : '';
        $nom = $this->nom ? substr($this->nom, 0, 1) : '';

        return strtoupper($prenom.$nom);
    }

    /**
     * Vérifie si l'utilisateur a complété son profil.
     */
    public function isProfilComplet(): bool
    {
        return null !== $this->nom
            && null !== $this->prenom
            && null !== $this->telephone
            && null !== $this->dateNaissance
            && $this->adresses->count() > 0;
    }

    /**
     * Représentation string de l'utilisateur.
     */
    public function __toString(): string
    {
        return $this->getNomComplet().' ('.$this->email.')';
    }

    public function getAnonymiseLe(): ?\DateTimeImmutable
    {
        return $this->anonymiseLe;
    }

    public function setAnonymiseLe(?\DateTimeImmutable $anonymiseLe): static
    {
        $this->anonymiseLe = $anonymiseLe;

        return $this;
    }

    public function isAnonymise(): bool
    {
        return null !== $this->anonymiseLe;
    }

    public function isEmailVerifie(): bool
    {
        return $this->emailVerifie;
    }

    public function setEmailVerifie(bool $emailVerifie): static
    {
        $this->emailVerifie = $emailVerifie;

        return $this;
    }

    public function getEmailEnAttente(): ?string
    {
        return $this->emailEnAttente;
    }

    public function setEmailEnAttente(?string $emailEnAttente): static
    {
        $this->emailEnAttente = $emailEnAttente;

        return $this;
    }

    public const ROLE_GESTIONNAIRE = 'ROLE_GESTIONNAIRE';

    /** Rôle « gestionnaire » (commandes, stock, catalogue) : seul rôle que l'administration peut donner ou retirer. */
    public function isGestionnaire(): bool
    {
        return in_array(self::ROLE_GESTIONNAIRE, $this->roles, true);
    }

    public function setGestionnaire(bool $gestionnaire): static
    {
        $roles = array_values(array_diff($this->roles, [self::ROLE_GESTIONNAIRE]));
        if ($gestionnaire) {
            $roles[] = self::ROLE_GESTIONNAIRE;
        }
        $this->roles = $roles;

        return $this;
    }
}
