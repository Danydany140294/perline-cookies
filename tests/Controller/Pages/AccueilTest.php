<?php

namespace App\Tests\Controller\Pages;

use App\Controller\HomeController;
use App\Entity\Produit;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Accueil (mosaïque « bento » branchée sur les tuiles et les réglages de l'administration). */
class AccueilTest extends WebTestCase
{
    private function produit(string $nom, int $stock = 10): Produit
    {
        return (new Produit())->setName($nom)->setStock($stock)->setIsActive(true);
    }

    public function testCookiesALaUneDAbordPuisEnVentePuisEpuises(): void
    {
        $a = $this->produit('A');
        $b = $this->produit('B');
        $c = $this->produit('C', 0);
        $d = $this->produit('D');
        $e = $this->produit('E');
        // B est à la une : il passe devant ; C (épuisé) passe après les cookies en vente ; 3 cookies au plus, sans doublon
        $this->assertSame([$b, $a, $d], HomeController::cookiesAccueil([$b], [$a, $b, $c, $d, $e]));
        $this->assertSame([$a, $d, $c], HomeController::cookiesAccueil([], [$a, $c, $d]));
        $this->assertSame([], HomeController::cookiesAccueil([], []));
    }

    public function testPageDAccueil(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');
        $this->assertResponseIsSuccessful();

        // Un seul titre principal (la grande tuile), disposition lue dans les Paramètres
        $this->assertCount(1, $crawler->filter('h1'));
        $this->assertSelectorExists('.bento .tuile--titre h1');
        $this->assertContains($crawler->filter('body')->attr('data-heros'), ['a', 'b']);
        $this->assertStringContainsString('page-accueil', (string) $crawler->filter('body')->attr('class'));
        // Chaque tuile est un lien unique (lien étiré) : aucune tuile sans lien
        $crawler->filter('.bento .tuile')->each(function ($t): void {
            $this->assertGreaterThanOrEqual(1, $t->filter('a')->count());
        });
        // Rubriques
        foreach (['#cookies', '#histoire', '#faq'] as $id) {
            $this->assertSelectorExists($id);
        }
        // Page refaite : plus aucune feuille de l'ancien site (Tailwind, Font Awesome)
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringNotContainsString('tailwind.css', $html);
        $this->assertStringNotContainsString('fontawesome', $html);
        $this->assertStringContainsString('css/site/finitions.css', $html);
        // Vidéo jamais chargée d'office
        $this->assertSelectorExists('video[preload="none"][data-src]');
    }
}
