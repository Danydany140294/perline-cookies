<?php

namespace App\Tests\Service;

use PHPUnit\Framework\TestCase;

/**
 * Aucun gabarit du site ne doit annoncer le « prix de base » de la box personnalisable (champ « prix », ignoré à la facturation) :
 * seuls prix6 / prix12 / prix24 sont facturés, donc seuls eux peuvent être affichés.
 */
class BoxPersoPrixAffichageTest extends TestCase
{
    public function testAucunGabaritNeLitLePrixDeBaseDeLaBoxPersonnalisable(): void
    {
        $dossier = \dirname(__DIR__, 2).'/templates';
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS));
        $fautifs = [];

        foreach ($iterateur as $fichier) {
            if (!str_ends_with($fichier->getFilename(), '.twig')) {
                continue;
            }
            if (preg_match('/box_personnalisable\.prix(?![0-9A-Za-z_])/', (string) file_get_contents($fichier->getPathname()))) {
                $fautifs[] = $fichier->getPathname();
            }
        }

        $this->assertSame([], $fautifs, 'Ces gabarits affichent le prix de base de la box personnalisable au lieu du prix de sa taille.');
    }

    public function testLaPageDesCookiesAnnonceLePrixDeLaBoxDe12Cookies(): void
    {
        // « Envie d'un assortiment ? » : le cadran sur l'accueil, le bandeau léger sur la page des cookies
        $racine = \dirname(__DIR__, 2).'/templates/';
        $this->assertStringContainsString('component/_bloc_box_cadran.html.twig', (string) file_get_contents($racine.'Page/home.html.twig'));
        $produits = (string) file_get_contents($racine.'Page/produits.html.twig');
        $this->assertStringContainsString('component/_bandeau_box.html.twig', $produits);
        $this->assertStringNotContainsString('_bloc_box_cadran', $produits, 'Le cadran reste propre à l\'accueil.');
        $this->assertFileDoesNotExist($racine.'component/_assortiment.html.twig', 'L\'ancien bandeau ne doit plus exister.');
        $this->assertStringContainsString('bp.prixMinimum', (string) file_get_contents($racine.'component/_bloc_box_cadran.html.twig'), 'La bannière annonce « dès » le prix le plus bas des tailles.');

        // Bandeau : chaque taille a SON prix (prix6 / prix12 / prix24), jamais le prix de base de la box
        $bandeau = (string) file_get_contents($racine.'component/_bandeau_box.html.twig');
        foreach (['bp.prix6', 'bp.prix12', 'bp.prix24'] as $prix) {
            $this->assertStringContainsString($prix, $bandeau);
        }
        $this->assertStringNotContainsString('bp.prix ', $bandeau);
        $this->assertStringNotContainsString('bp.prix|', $bandeau);
    }
}
