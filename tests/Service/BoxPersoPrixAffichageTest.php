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
        $dossier = \dirname(__DIR__, 2) . '/templates';
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dossier, \FilesystemIterator::SKIP_DOTS));
        $fautifs = [];

        foreach ($iterateur as $fichier) {
            if (!str_ends_with($fichier->getFilename(), '.twig') || str_contains($fichier->getPathname(), DIRECTORY_SEPARATOR . 'labo' . DIRECTORY_SEPARATOR)) {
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
        // Phase 5 : la bannière « Envie d'un assortiment ? » (pages des cookies et accueil) est un composant commun
        $page = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/Page/produits.html.twig');
        $this->assertStringContainsString('component/_assortiment.html.twig', $page);
        $source = (string) file_get_contents(\dirname(__DIR__, 2) . '/templates/component/_assortiment.html.twig');

        $this->assertStringContainsString('bp.prixMinimum', $source, 'La bannière annonce « dès » le prix le plus bas des tailles.');
    }
}
