<?php

namespace App\Twig;

use App\Demo\ComptesDemo;
use App\Entity\Box;
use App\Entity\Produit;
use App\Repository\ProduitRepository;
use App\Security\GardeDemo;
use App\Service\ApercuBoutiqueReelle;
use App\Service\IdentiteBoutique;
use App\Service\ImagesResponsives;
use App\Service\ParametresBoutique;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Données communes à toutes les pages du site (barre de navigation) : liste des cookies pour la recherche.
 * Calculée une seule fois par requête, à la demande.
 */
class SiteExtension extends AbstractExtension
{
    /** @var list<array{nom: string, prix: string, img: string}>|null */
    private ?array $catalogue = null;

    public function __construct(
        private readonly ProduitRepository $produits,
        private readonly ImagesResponsives $images,
        private readonly Packages $packages,
        private readonly UrlGeneratorInterface $urls,
        private readonly ParametresBoutique $parametres,
        private readonly IdentiteBoutique $boutique,
        private readonly ComptesDemo $comptesDemo,
        private readonly GardeDemo $gardeDemo,
        private readonly ApercuBoutiqueReelle $apercu,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('catalogue_recherche', $this->catalogueRecherche(...)),
            new TwigFunction('lien_produit', $this->lienProduit(...)),
            new TwigFunction('lien_box', $this->lienBox(...)),
            new TwigFunction('photo_url', $this->photoUrl(...)),
            // Thème du site (couleurs et polices), réglé dans les Paramètres de la boutique ; toujours une valeur connue
            new TwigFunction('theme_site', fn (): string => $this->parametres->theme()),
            new TwigFunction('nom_court_boutique', fn (): string => $this->boutique->nomCourt()),
            new TwigFunction('inscription_ouverte', fn (): bool => $this->gardeDemo->inscriptionOuverte()),
            new TwigFunction('achat_invite_ouvert', fn (): bool => $this->gardeDemo->achatInviteOuvert()),
            // Comptes de démonstration affichés sur la page de connexion : seulement en mode démonstration
            // (masqués aussi pendant l'« Aperçu boutique réelle » de l'administrateur principal)
            new TwigFunction('comptes_demo', fn (): array => $this->boutique->modeDemo() && !$this->apercu->actif() ? $this->comptesDemo->comptes() : []),
            // Badge « Aperçu, démo active » : l'administrateur principal voit le site sans le mode démo, lui seul
            new TwigFunction('apercu_boutique_reelle', fn (): bool => $this->boutique->modeDemo() && $this->apercu->actif()),
        ];
    }

    /**
     * Adresse d'une seule variante WebP d'une photo (pour les listes construites en JavaScript) : la plus petite
     * variante d'au moins $largeur pixels, sinon la plus grande, sinon la photo d'origine.
     */
    public function photoUrl(string $chemin, int $largeur = 480): string
    {
        $chemin = ltrim($chemin, '/');
        $dossier = \dirname($chemin);
        $variantes = $this->images->variantes($this->images->racinePublique().'/'.$dossier, pathinfo($chemin, \PATHINFO_FILENAME))['webp'];
        if ([] === $variantes) {
            return $this->packages->getUrl($chemin);
        }
        ksort($variantes);
        $choix = end($variantes);
        foreach ($variantes as $l => $fichier) {
            if ($l >= $largeur) {
                $choix = $fichier;
                break;
            }
        }

        return $this->packages->getUrl($dossier.'/'.$choix);
    }

    /**
     * Cookies affichés au catalogue (nom, prix affiché, petite photo) pour les suggestions de la recherche.
     *
     * @return list<array{nom: string, prix: string, img: string}>
     */
    public function catalogueRecherche(): array
    {
        if (null !== $this->catalogue) {
            return $this->catalogue;
        }
        $this->catalogue = [];
        foreach ($this->produits->findAffichables(['name' => 'ASC']) as $p) {
            $this->catalogue[] = [
                'nom' => (string) $p->getName(),
                'prix' => number_format((float) $p->getPrix(), 2, ',', ' ').' €',
                'img' => $this->petitePhoto((string) ($p->getPhotoPrincipale() ?? $p->getImage())),
            ];
        }

        return $this->catalogue;
    }

    /** Adresse de la fiche d'un cookie : /produits/{id}/{nom-du-cookie} (sans fiche : la liste des cookies). */
    public function lienProduit(Produit $produit): string
    {
        try {
            return $this->urls->generate('app_produit', ['id' => $produit->getId(), 'slug' => self::slug((string) $produit->getName())]);
        } catch (RouteNotFoundException) {
            return $this->urls->generate('app_produits').'#cookie-'.$produit->getId();
        }
    }

    /** Adresse de la fiche d'une box toute prête : /box/{id}/{nom-de-la-box} (la box personnalisable : le composeur). */
    public function lienBox(Box $box): string
    {
        if ('fixe' !== $box->getType()) {
            return $this->urls->generate('app_box').'#composer';
        }

        return $this->urls->generate('app_box_fiche', ['id' => $box->getId(), 'slug' => self::slug((string) $box->getNom())]);
    }

    /** Nom du cookie pour l'adresse : minuscules, sans accent ni espace (« Cookie Caramel Salé » => « cookie-caramel-sale ») */
    public static function slug(string $nom): string
    {
        return strtolower((string) (new AsciiSlugger('fr'))->slug(str_replace('&', ' ', $nom)));
    }

    /** Plus petite variante WebP de la photo (sinon l'original) */
    private function petitePhoto(string $image): string
    {
        if ('' === $image) {
            return '';
        }
        $nom = pathinfo($image, \PATHINFO_FILENAME);
        $variantes = $this->images->variantes($this->images->racinePublique().'/uploads/produits', $nom)['webp'];
        if ([] !== $variantes) {
            ksort($variantes);

            return $this->packages->getUrl('uploads/produits/'.reset($variantes));
        }

        return $this->packages->getUrl('uploads/produits/'.$image);
    }
}
