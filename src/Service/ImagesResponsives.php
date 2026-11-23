<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Images responsives : à partir d'une image source, génère des variantes AVIF et WebP à plusieurs largeurs
 * (nom-320.avif, nom-320.webp, nom-640.avif...), sans jamais agrandir ni déformer la source (proportions conservées,
 * aucune variante plus large que la source ; la largeur d'origine est elle-même une variante). Aucune retouche : couleurs
 * et cadrage identiques, seul le format et la taille changent.
 *
 * Les gabarits utilisent la fonction Twig `image()` (App\Twig\ImagesExtension) qui produit <picture> avec srcset.
 */
class ImagesResponsives
{
    public const QUALITE_WEBP = 82;
    public const QUALITE_AVIF = 52;
    /** Largeurs par défaut des cartes et fiches (la plus grande est un plafond, la source reste la limite). */
    public const LARGEURS = [320, 480, 640, 960, 1280];

    public function __construct(#[Autowire('%kernel.project_dir%')] private string $racine)
    {
    }

    public function racinePublique(): string
    {
        return $this->racine . '/public';
    }

    /**
     * Génère les variantes d'une source dans $dossierSortie (créé au besoin).
     *
     * @param list<int> $largeurs
     *
     * @return list<string> fichiers écrits (chemins absolus)
     */
    public function generer(string $source, string $dossierSortie, ?string $nom = null, array $largeurs = self::LARGEURS, bool $forcer = false): array
    {
        $contenu = @file_get_contents($source);
        $image = $contenu === false ? false : @imagecreatefromstring($contenu);
        if ($image === false) {
            throw new \RuntimeException(sprintf('Image illisible : %s', $source));
        }
        (new Filesystem())->mkdir($dossierSortie);
        $nom ??= pathinfo($source, PATHINFO_FILENAME);
        $largeurSource = imagesx($image);
        $hauteurSource = imagesy($image);

        // Largeurs réellement produites : celles qui sont ≤ source, et la source elle-même si elle est sous le plafond
        $plafond = max($largeurs);
        $cibles = array_values(array_unique(array_filter($largeurs, static fn (int $w): bool => $w < $largeurSource)));
        $cibles[] = min($largeurSource, $plafond);
        $cibles = array_values(array_unique($cibles));
        sort($cibles);

        $ecrits = [];
        foreach ($cibles as $largeur) {
            $webp = sprintf('%s/%s-%d.webp', $dossierSortie, $nom, $largeur);
            $avif = sprintf('%s/%s-%d.avif', $dossierSortie, $nom, $largeur);
            if (!$forcer && is_file($webp) && is_file($avif)) {
                continue;
            }
            $hauteur = (int) round($hauteurSource * $largeur / $largeurSource);
            if ($largeur === $largeurSource) {
                $copie = $image;
            } else {
                $copie = imagecreatetruecolor($largeur, max(1, $hauteur));
                imagealphablending($copie, false);
                imagesavealpha($copie, true);
                imagefill($copie, 0, 0, imagecolorallocatealpha($copie, 0, 0, 0, 127));
                imagecopyresampled($copie, $image, 0, 0, 0, 0, $largeur, max(1, $hauteur), $largeurSource, $hauteurSource);
            }
            imagepalettetotruecolor($copie);
            imagealphablending($copie, false);
            imagesavealpha($copie, true);
            imagewebp($copie, $webp, self::QUALITE_WEBP);
            if (function_exists('imageavif')) {
                imageavif($copie, $avif, self::QUALITE_AVIF, 6);
                $ecrits[] = $avif;
            }
            $ecrits[] = $webp;
            if ($copie !== $image) {
                imagedestroy($copie);
            }
        }
        imagedestroy($image);

        return $ecrits;
    }

    /**
     * Variantes existantes d'une image : ['webp' => [largeur => fichier], 'avif' => [...]], triées par largeur.
     *
     * @return array{webp: array<int, string>, avif: array<int, string>}
     */
    public function variantes(string $dossierAbsolu, string $nom): array
    {
        $resultat = ['webp' => [], 'avif' => []];
        foreach (glob($dossierAbsolu . '/' . $nom . '-*.{webp,avif}', GLOB_BRACE) ?: [] as $fichier) {
            if (preg_match('/-(\d+)\.(webp|avif)$/', $fichier, $m) && basename($fichier, '.' . $m[2]) === $nom . '-' . $m[1]) {
                $resultat[$m[2]][(int) $m[1]] = basename($fichier);
            }
        }
        ksort($resultat['webp']);
        ksort($resultat['avif']);

        return $resultat;
    }
}
