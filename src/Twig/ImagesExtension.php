<?php

namespace App\Twig;

use App\Service\ImagesResponsives;
use Symfony\Component\Asset\Packages;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFunction;

/**
 * {{ image('uploads/produits/cookie-chocolat.jpg', 'Cookie Chocolat', '(min-width: 1024px) 300px, 80vw', {class: 'photo'}) }}
 *
 * Produit <picture> (AVIF, WebP) avec srcset et dimensions réelles (pas de saut de mise en page), chargement différé par défaut.
 * Si aucune variante n'existe (image envoyée avant la mise en place, ou source ancienne), retombe sur l'image d'origine.
 */
class ImagesExtension extends AbstractExtension
{
    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(private ImagesResponsives $images, private Packages $packages)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('image', $this->image(...), ['is_safe' => ['html']])];
    }

    /**
     * @param array<string, string|int|bool|null> $attributs class, id, loading (lazy|eager), fetchpriority, style, data-*
     */
    public function image(string $chemin, string $alt, string $sizes = '100vw', array $attributs = []): Markup
    {
        $chemin = ltrim($chemin, '/');
        $dossier = dirname($chemin);
        $nom = pathinfo($chemin, PATHINFO_FILENAME);
        $variantes = $this->variantes($dossier, $nom);
        $attrs = $this->attributs($attributs + ['loading' => 'lazy', 'decoding' => 'async']);

        if ($variantes['webp'] === []) { // pas de variantes : image d'origine telle quelle
            return new Markup(sprintf('<img src="%s" alt="%s"%s>', $this->e($this->packages->getUrl($chemin)), $this->e($alt), $attrs), 'UTF-8');
        }

        $largeurs = array_keys($variantes['webp']);
        $milieu = $largeurs[(int) floor((count($largeurs) - 1) / 2)];
        $plusGrande = max($largeurs);
        $hauteur = $variantes['hauteurs'][$plusGrande] ?? null;
        $html = '<picture>';
        foreach (['avif' => 'image/avif', 'webp' => 'image/webp'] as $format => $type) {
            if ($variantes[$format] !== []) {
                $html .= sprintf('<source type="%s" srcset="%s" sizes="%s">', $type, $this->e($this->srcset($dossier, $variantes[$format])), $this->e($sizes));
            }
        }
        $html .= sprintf(
            '<img src="%s" alt="%s" width="%d"%s%s></picture>',
            $this->e($this->packages->getUrl($dossier . '/' . $variantes['webp'][$milieu])),
            $this->e($alt),
            $plusGrande,
            $hauteur !== null ? sprintf(' height="%d"', $hauteur) : '',
            $attrs
        );

        return new Markup($html, 'UTF-8');
    }

    /** @return array{webp: array<int, string>, avif: array<int, string>, hauteurs: array<int, int>} */
    private function variantes(string $dossier, string $nom): array
    {
        $cle = $dossier . '/' . $nom;
        if (!isset($this->cache[$cle])) {
            $absolu = $this->images->racinePublique() . '/' . $dossier;
            $v = $this->images->variantes($absolu, $nom);
            $hauteurs = [];
            if ($v['webp'] !== []) {
                $plusGrande = max(array_keys($v['webp']));
                $taille = @getimagesize($absolu . '/' . $v['webp'][$plusGrande]);
                if ($taille !== false) {
                    $hauteurs[$plusGrande] = $taille[1];
                }
            }
            $this->cache[$cle] = $v + ['hauteurs' => $hauteurs];
        }

        return $this->cache[$cle];
    }

    /** @param array<int, string> $fichiers */
    private function srcset(string $dossier, array $fichiers): string
    {
        $parties = [];
        foreach ($fichiers as $largeur => $fichier) {
            $parties[] = sprintf('%s %dw', $this->packages->getUrl($dossier . '/' . $fichier), $largeur);
        }

        return implode(', ', $parties);
    }

    /** @param array<string, string|int|bool|null> $attributs */
    private function attributs(array $attributs): string
    {
        $html = '';
        foreach ($attributs as $nom => $valeur) {
            if ($valeur === null || $valeur === false || !preg_match('/^(class|id|loading|decoding|fetchpriority|style|data-[a-z0-9-]+|title)$/', (string) $nom)) {
                continue;
            }
            $html .= sprintf(' %s="%s"', $nom, $this->e((string) $valeur));
        }

        return $html;
    }

    private function e(string $valeur): string
    {
        return htmlspecialchars($valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
