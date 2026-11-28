<?php

namespace App\Twig;

use App\Repository\ProduitRepository;
use App\Service\ImagesResponsives;
use Symfony\Component\Asset\Packages;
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
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('catalogue_recherche', $this->catalogueRecherche(...))];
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
                'prix' => number_format((float) $p->getPrix(), 2, ',', ' ') . ' €',
                'img' => $this->petitePhoto((string) $p->getImage()),
            ];
        }

        return $this->catalogue;
    }

    /** Plus petite variante WebP de la photo (sinon l'original) */
    private function petitePhoto(string $image): string
    {
        if ('' === $image) {
            return '';
        }
        $nom = pathinfo($image, \PATHINFO_FILENAME);
        $variantes = $this->images->variantes($this->images->racinePublique() . '/uploads/produits', $nom)['webp'];
        if ([] !== $variantes) {
            ksort($variantes);

            return $this->packages->getUrl('uploads/produits/' . reset($variantes));
        }

        return $this->packages->getUrl('uploads/produits/' . $image);
    }
}
