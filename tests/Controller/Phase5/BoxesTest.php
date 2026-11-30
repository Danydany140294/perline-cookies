<?php

namespace App\Tests\Controller\Phase5;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Phase 5 : page des boxes (boxes toutes prêtes et composeur en fenêtre). */
class BoxesTest extends WebTestCase
{
    public function testPageDesBoxes(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/box');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('h1'));
        $this->assertStringContainsString('page-box', (string) $crawler->filter('body')->attr('class'));

        // Chaque box toute prête : un vrai formulaire d'ajout, ou un bouton « Indisponible » désactivé
        $crawler->filter('.box-carte')->each(function ($carte): void {
            $formulaires = $carte->filter('form[data-ajout]');
            if ($formulaires->count()) {
                $this->assertStringStartsWith('/panier/ajouter-box/', (string) $formulaires->attr('action'));
            } else {
                $this->assertSame('Indisponible', trim($carte->filter('button[disabled]')->text()));
            }
        });

        // Composeur : prix par taille lus en base, envoi vers le panier
        if ($crawler->filter('#composeur')->count()) {
            $this->assertSame('/panier/ajouter-box-personnalisable', $crawler->filter('#composeur')->attr('data-envoi'));
            $this->assertCount(3, $crawler->filter('#composeur input[name="taille"]'));
            $this->assertSelectorExists('#box-prices[data-prix6][data-prix12][data-prix24]');
        }
        $this->assertStringNotContainsString('tailwind.css', (string) $client->getResponse()->getContent());
    }
}
