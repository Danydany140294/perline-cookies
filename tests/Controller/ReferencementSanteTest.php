<?php

namespace App\Tests\Controller;

use App\Controller\SeoController;
use App\Service\IdentiteBoutique;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Référencement (robots.txt, sitemap.xml, données produits) et page de santé. */
class ReferencementSanteTest extends WebTestCase
{
    public function testModeDemonstrationJamaisIndexe(): void
    {
        $client = static::createClient();
        $client->request('GET', '/robots.txt');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString("User-agent: *\nDisallow: /\n", (string) $client->getResponse()->getContent());

        $client->request('GET', '/');
        $this->assertSame('noindex, nofollow', $client->getResponse()->headers->get('X-Robots-Tag'));
    }

    public function testRobotsDUneBoutiqueReelle(): void
    {
        static::createClient();
        $controleur = static::getContainer()->get(SeoController::class);
        $texte = (string) $controleur->robots(new IdentiteBoutique(['mode_demo' => false]))->getContent();

        $this->assertStringNotContainsString("Disallow: /\n", $texte);
        foreach (['/admin', '/paiement', '/compte', '/panier'] as $zone) {
            $this->assertStringContainsString('Disallow: ' . $zone . "\n", $texte);
        }
        $this->assertMatchesRegularExpression('#Sitemap: https?://[^\s]+/sitemap\.xml#', $texte);
    }

    public function testSitemapValide(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sitemap.xml');
        $this->assertResponseIsSuccessful();
        $xml = simplexml_load_string((string) $client->getResponse()->getContent());
        $this->assertNotFalse($xml);
        $adresses = array_map(static fn ($u) => (string) $u->loc, iterator_to_array($xml->url, false));
        $this->assertCount(count(SeoController::PAGES_SITEMAP), $adresses);
        $this->assertContains('http://localhost/produits', $adresses);
        $this->assertContains('http://localhost/box', $adresses);
    }

    public function testDonneesProduitsSansAvis(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/produits');
        $this->assertResponseIsSuccessful();
        $scripts = $crawler->filter('script[type="application/ld+json"]');
        $this->assertGreaterThan(0, $scripts->count());
        $donnees = json_decode($scripts->first()->text(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('ItemList', $donnees['@type']);
        foreach ($donnees['itemListElement'] as $element) {
            $produit = $element['item'];
            $this->assertSame('Product', $produit['@type']);
            $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $produit['offers']['price']);
            $this->assertSame('EUR', $produit['offers']['priceCurrency']);
            $this->assertArrayNotHasKey('aggregateRating', $produit, 'jamais de note inventée');
            $this->assertArrayNotHasKey('review', $produit, 'jamais d\'avis inventé');
        }
    }

    public function testPageDeSante(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sante');
        $this->assertResponseIsSuccessful();
        $etat = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame('ok', $etat['statut']);
        $this->assertSame('ok', $etat['base']);
        $this->assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
    }
}
