<?php

namespace App\Twig;

use App\Entity\Box;
use App\Entity\Produit;
use App\Service\IdentiteBoutique;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFunction;

/**
 * Données produits pour les moteurs de recherche (schema.org, format JSON-LD) : nom, photo, description, prix,
 * disponibilité. Uniquement des données réelles du catalogue : JAMAIS d'avis ni de note (aucun avis vérifié n'existe).
 *   {{ donnees_structurees_catalogue(produits, 'app_produits') }}.
 */
class DonneesStructureesExtension extends AbstractExtension
{
    public function __construct(private UrlGeneratorInterface $urls, private Packages $assets, private IdentiteBoutique $boutique)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('donnees_structurees_catalogue', $this->catalogue(...), ['is_safe' => ['html']]),
            new TwigFunction('donnees_structurees_boutique', $this->boutique(...), ['is_safe' => ['html']]),
        ];
    }

    /** @param iterable<Produit|Box> $articles */
    public function catalogue(iterable $articles, string $route): Markup
    {
        $page = $this->urls->generate($route, [], UrlGeneratorInterface::ABSOLUTE_URL);
        $elements = [];
        $position = 0;
        foreach ($articles as $article) {
            $produit = $this->produit($article, $page);
            if (null !== $produit) {
                $elements[] = ['@type' => 'ListItem', 'position' => ++$position, 'item' => $produit];
            }
        }

        return $this->script(['@context' => 'https://schema.org', '@type' => 'ItemList', 'url' => $page, 'itemListElement' => $elements]);
    }

    public function boutique(): Markup
    {
        $accueil = $this->urls->generate('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->script(array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $this->boutique->get('nom_marque'),
            'url' => $accueil,
            // Logo pour Google (résultats de recherche) : le logo entier sur fond blanc, carré, 600 px (minimum demandé : 112 px)
            'logo' => $this->absolue('asset/logo-organisation.png', $accueil),
            'email' => $this->boutique->get('email_contact') ?: null,
        ]));
    }

    /** @return array<string, mixed>|null */
    private function produit(Produit|Box $article, string $page): ?array
    {
        if ($article instanceof Produit) {
            [$nom, $prix, $image, $dossier, $disponible] = [$article->getName(), $article->getPrix(), $article->getImage(), 'produits', $article->isDisponible()];
        } else {
            $perso = 'personnalisable' === $article->getType();
            [$nom, $prix, $image, $dossier, $disponible] = [$article->getNom(), $perso ? $article->getPrixMinimum() : $article->getPrix(), $article->getImage(), 'boxs', $article->isActive() && ($perso || $article->getStockDisponible() > 0)];
        }
        if (!$nom || null === $prix || $prix <= 0) {
            return null;
        }

        return array_filter([
            '@type' => 'Product',
            'name' => $nom,
            'description' => $article->getDescription() ?: null,
            'image' => $image ? $this->absolue('uploads/'.$dossier.'/'.$image, $page) : null,
            'brand' => ['@type' => 'Brand', 'name' => $this->boutique->get('nom_marque')],
            'offers' => [
                '@type' => 'Offer',
                'price' => number_format((float) $prix, 2, '.', ''),
                'priceCurrency' => 'EUR',
                'availability' => $disponible ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url' => $page,
            ],
        ]);
    }

    private function absolue(string $chemin, string $base): string
    {
        $parties = parse_url($base);

        return sprintf('%s://%s%s%s', $parties['scheme'] ?? 'https', $parties['host'] ?? 'localhost', isset($parties['port']) ? ':'.$parties['port'] : '', $this->assets->getUrl($chemin));
    }

    /** @param array<string, mixed> $donnees */
    private function script(array $donnees): Markup
    {
        // JSON_HEX_TAG : un texte contenant « </script> » ne peut pas sortir de la balise
        $json = json_encode($donnees, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_THROW_ON_ERROR);

        return new Markup('<script type="application/ld+json">'.$json.'</script>', 'UTF-8');
    }
}
