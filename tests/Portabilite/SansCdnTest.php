<?php

namespace App\Tests\Portabilite;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Le site ne charge rien depuis Internet : aucune feuille de style, police ou script venant d'un autre serveur
 * (sauf Stripe.js, que Stripe interdit de copier). Les liens cliquables vers d'autres sites restent permis.
 */
class SansCdnTest extends TestCase
{
    private const EXCEPTIONS = ['https://js.stripe.com/'];

    public function testAucuneRessourceExterieureDansLesGabaritsEtLesFeuillesDeStyle(): void
    {
        $racine = dirname(__DIR__, 2);
        $trouvees = [];
        $fichiers = (new Finder())->files()->in([$racine . '/templates', $racine . '/public/css', $racine . '/public/js'])->name(['*.twig', '*.css', '*.js']);
        foreach ($fichiers as $fichier) {
            $contenu = $fichier->getContents();
            // <script src>, <link href> (feuille, police, préchargement), @import et url() des feuilles de style
            preg_match_all('#(?:<script[^>]+src|<link[^>]+href|@import\s+url\(|url\()\s*=?\s*["\']?(https?:)?//[^"\')\s]+#i', $contenu, $m);
            foreach ($m[0] as $occurrence) {
                foreach (self::EXCEPTIONS as $exception) {
                    if (str_contains($occurrence, $exception)) {
                        continue 2;
                    }
                }
                $trouvees[] = $fichier->getRelativePathname() . ' : ' . $occurrence;
            }
        }

        $this->assertSame([], $trouvees, "Ressource chargée depuis Internet : copiez-la dans public/vendor/ (voir scripts/dependances-front.mjs).");
    }

    public function testLesFichiersLocauxExistent(): void
    {
        $public = dirname(__DIR__, 2) . '/public/';
        // Phase 5 : CSS maison (plus de Tailwind ni de Font Awesome), polices hébergées dans public/fonts
        foreach (['css/site/base.css', 'css/site/finitions.css', 'vendor/swiper/swiper-bundle.min.js', 'fonts/fraunces-latin-wght-normal.woff2', 'fonts/dm-sans-latin-wght-normal.woff2', 'fonts/pacifico-latin-400-normal.woff2'] as $f) {
            $this->assertFileExists($public . $f);
        }
        foreach (['css/tailwind.css', 'vendor/fontawesome'] as $f) {
            $this->assertFileDoesNotExist($public . $f, 'ancien style retiré');
        }
    }
}
