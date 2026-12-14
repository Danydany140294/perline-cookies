<?php

namespace App\Tests\Controller\Pages;

use App\Controller\ProduitsController;
use App\Entity\Produit;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Liste des cookies (carrousel « À la une » sur les vraies données, liste filtrable, rendu sans JavaScript). */
class ListeCookiesTest extends WebTestCase
{
    private function produit(string $nom): Produit
    {
        return (new Produit())->setName($nom)->setStock(10)->setIsActive(true);
    }

    public function testCarrouselALaUnePuisNouveautesPuisVentesSansDoublon(): void
    {
        $a = $this->produit('A');
        $b = $this->produit('B');
        $c = $this->produit('C');
        $v = ProduitsController::vitrine([$a], [$a, $b], [$c, $b]);
        $this->assertSame([$a, $b, $c], array_column($v, 'p'));
        $this->assertSame(['Vedette', 'Nouveauté', 'Meilleure vente'], array_column($v, 'tag'));
        // Rien de saisi, aucune vente : pas de carrousel (rien d'inventé)
        $this->assertSame([], ProduitsController::vitrine([], [], []));
    }

    public function testListeRendueParLeServeurEtDonneesDeLaListe(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/produits');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('h1'));

        $json = $crawler->filter('#donneesCookies');
        if (0 === $json->count()) {
            $this->assertSelectorExists('.etat-vide'); // base de test sans cookie : état vide

            return;
        }
        $items = json_decode($json->text(), true);
        // Sans JavaScript : tous les cookies sont déjà dans la page, chacun avec son lien et son ajout au panier
        $this->assertCount(\count($items), $crawler->filter('#grille .carte'));
        foreach ($items as $p) {
            foreach (['nom', 'prix', 'lien', 'ajout', 'img', 'stock', 'nouveaute', 'allergenes', 'connus'] as $cle) {
                $this->assertArrayHasKey($cle, $p);
            }
            $this->assertStringStartsWith('/panier/ajouter-produit/', $p['ajout']);
        }
        // Barre de filtres masquée sans JavaScript
        $this->assertNotNull($crawler->filter('.cookies-barre')->attr('hidden'));
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringNotContainsString('tailwind.css', $html);
        $this->assertStringContainsString('application/ld+json', $html);
    }
}
