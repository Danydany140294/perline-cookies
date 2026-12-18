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
        // le bloc « Envie d'un assortiment ? » (page des cookies et accueil) est UN composant commun : le cadran
        foreach (['produits', 'home'] as $gabarit) {
            $page = (string) file_get_contents(\dirname(__DIR__, 2).'/templates/Page/'.$gabarit.'.html.twig');
            $this->assertStringContainsString('component/_bloc_box_cadran.html.twig', $page, $gabarit);
        }
        $this->assertFileDoesNotExist(\dirname(__DIR__, 2).'/templates/component/_assortiment.html.twig', 'L\'ancien bandeau ne doit plus exister.');
        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/templates/component/_bloc_box_cadran.html.twig');

        $this->assertStringContainsString('bp.prixMinimum', $source, 'La bannière annonce « dès » le prix le plus bas des tailles.');
    }
}
