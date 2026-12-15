<?php

namespace App\Service;

use App\Entity\Produit;
use App\Entity\TuileAccueil;
use App\Repository\ProduitRepository;
use App\Repository\TuileAccueilRepository;

/**
 * Tuiles de la mosaïque de l'accueil : valeurs par défaut de chaque rôle, remplacées champ par champ par ce que
 * l'administration a saisi. Sans aucune ligne en base, la mosaïque est celle par défaut. Les données calculées
 * (prix du cookie, nombre de saveurs, seuil de livraison offerte) ne sont jamais saisies : seul leur texte d'habillage l'est.
 */
class TuilesAccueil
{
    /** Valeurs par défaut des rôles (textes de la maquette validée). */
    public const DEFAUTS = [
        'titre' => ['titre' => 'Cookies d\'exception', 'texte' => 'Des recettes artisanales, des ingrédients d\'exception.', 'bouton' => 'Découvrir nos cookies', 'lien' => 'cookies'],
        'vedette' => ['titre' => null, 'texte' => null, 'bouton' => null, 'lien' => 'cookies'],
        'nouveaute' => ['titre' => 'Nouveauté', 'texte' => null, 'bouton' => null, 'lien' => 'cookies'],
        'boxes' => ['titre' => 'Boxes à offrir ou à s\'offrir', 'texte' => null, 'bouton' => null, 'lien' => 'boxes'],
        // Masquée par défaut (absente de la maquette de l'accueil) : la cocher « Affichée » dans l'administration la fait revenir
        'livraison' => ['titre' => 'Livraison offerte', 'texte' => null, 'bouton' => null, 'lien' => 'faq', 'actif' => false],
        'saveurs' => ['titre' => 'saveurs de cookies', 'texte' => null, 'bouton' => null, 'lien' => 'cookies'],
        'artisan' => ['titre' => 'Fabrication artisanale', 'texte' => null, 'bouton' => null, 'lien' => 'cookies'],
        'info' => ['titre' => 'Allergènes : toutes les informations', 'texte' => null, 'bouton' => null, 'lien' => 'faq'],
    ];

    public function __construct(private readonly TuileAccueilRepository $depot, private readonly ProduitRepository $produits)
    {
    }

    /**
     * @param bool $nouveauteExiste vrai s'il existe une vraie nouveauté : sinon la tuile « nouveauté » n'est pas affichée
     *
     * @return list<array<string, mixed>> tuiles à afficher, dans l'ordre
     */
    public function tuiles(bool $nouveauteExiste = false): array
    {
        // Sans cookie choisi pour la tuile : le premier cookie « mis à la une » encore en vente, sinon le premier disponible
        $aLaUne = array_values(array_filter($this->produits->findMisEnAvant(), static fn (Produit $p): bool => $p->isDisponible()));
        $vedetteAuto = $aLaUne[0] ?? $this->produits->findDisponibles(['id' => 'ASC'], 1)[0] ?? null;

        return self::resoudre($this->depot->parRole(), $vedetteAuto, $nouveauteExiste);
    }

    /**
     * Fusionne défauts et personnalisations (fonction pure, testée sans base).
     *
     * @param array<string, TuileAccueil> $personnalisees
     *
     * @return list<array<string, mixed>>
     */
    public static function resoudre(array $personnalisees, ?Produit $vedetteAuto, bool $nouveauteExiste): array
    {
        $tuiles = [];
        $position = 0;
        foreach (self::DEFAUTS as $role => $defaut) {
            $p = $personnalisees[$role] ?? null;
            ++$position;
            if ('nouveaute' === $role && !$nouveauteExiste) {
                continue; // pas de vraie nouveauté : la tuile n'existe pas
            }
            if (null !== $p && !$p->isActive() && 'titre' !== $role) {
                continue; // tuile masquée (la grande tuile titre ne peut pas l'être : c'est le seul h1 de la page)
            }
            if (null === $p && false === ($defaut['actif'] ?? true)) {
                continue; // tuile masquée par défaut, tant que l'administration ne l'a pas affichée
            }
            $produit = 'vedette' === $role ? ($p?->getProduit() ?? $vedetteAuto) : null;
            if ('vedette' === $role && null !== $produit && !$produit->isDisponible()) {
                $produit = $vedetteAuto; // le cookie choisi n'est plus en vente : repli automatique
            }
            $tuiles[] = [
                'role' => $role,
                'ordre' => $p?->getOrdre() ?? $position * 10,
                'titre' => $p?->getTitre() ?? $defaut['titre'],
                'texte' => $p?->getTexte() ?? $defaut['texte'],
                'bouton' => $p?->getLibelleBouton() ?? $defaut['bouton'],
                'lien' => $p?->getLien() ?? $defaut['lien'],
                'image' => $p?->getImage(),
                'imageAlt' => $p?->getImageAlt(),
                'video' => $p?->getVideo(),
                'pointX' => $p?->getPointX() ?? 50,
                'pointY' => $p?->getPointY() ?? 50,
                'produit' => $produit,
            ];
        }
        usort($tuiles, static fn (array $a, array $b): int => [$a['ordre'], $a['role']] <=> [$b['ordre'], $b['role']]);

        return $tuiles;
    }
}
