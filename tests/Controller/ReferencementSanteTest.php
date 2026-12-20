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
            $this->assertStringContainsString('Disallow: '.$zone."\n", $texte);
        }
        $this->assertMatchesRegularExpression('#Sitemap: https?://[^\s]+/sitemap\.xml#', $texte);
    }

    /** Ajouté à l'écran d'accueil d'un téléphone : ouvert en plein écran comme une application, avec ses icônes. */
    public function testManifesteModeApplication(): void
    {
        $client = static::createClient();
        $client->request('GET', '/manifest.webmanifest');
        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('application/manifest+json', (string) $client->getResponse()->headers->get('Content-Type'));
        $m = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('/', $m['start_url']);
        $this->assertSame('/', $m['scope']);
        $this->assertNotSame('', $m['name']);
        $this->assertLessThanOrEqual(12, mb_strlen($m['short_name']));
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $m['theme_color']);
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $m['background_color']);
        $tailles = array_column($m['icons'], 'sizes');
        $this->assertContains('192x192', $tailles);
        $this->assertContains('512x512', $tailles);
        foreach ($m['icons'] as $icone) {
            $this->assertFileExists(dirname(__DIR__, 2).'/public'.$icone['src']);
            [$l, $h] = getimagesize(dirname(__DIR__, 2).'/public'.$icone['src']);
            $this->assertSame($icone['sizes'], $l.'x'.$h);
        }

        // Balises pour iPhone (Safari lit surtout celles-ci) et zones de sécurité
        $crawler = $client->request('GET', '/');
        $this->assertSame('yes', $crawler->filter('meta[name="apple-mobile-web-app-capable"]')->attr('content'));
        $this->assertSame('default', $crawler->filter('meta[name="apple-mobile-web-app-status-bar-style"]')->attr('content'));
        $this->assertSame($m['short_name'], $crawler->filter('meta[name="apple-mobile-web-app-title"]')->attr('content'));
        $this->assertSame($m['theme_color'], $crawler->filter('meta[name="theme-color"]')->attr('content'));
        $this->assertSame('180x180', $crawler->filter('link[rel="apple-touch-icon"]')->attr('sizes'));
        $this->assertStringContainsString('viewport-fit=cover', (string) $crawler->filter('meta[name="viewport"]')->attr('content'));
    }

    public function testNomCourtDeLaMarque(): void
    {
        $this->assertSame('Perline', (new IdentiteBoutique(['nom_marque' => "Perline Cookies d'exception"]))->nomCourt());
        $this->assertSame('Bisou Bio', (new IdentiteBoutique(['nom_marque' => 'Bisou Bio']))->nomCourt());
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
