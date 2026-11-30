<?php

namespace App\Tests\Controller\Phase5;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Phase 5 : barre de navigation du nouveau design (ordinateur et mobile), sur une page publique. */
class BarreNavigationTest extends WebTestCase
{
    public function testBarresOrdinateurEtMobile(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/contact');
        $this->assertResponseIsSuccessful();

        // Lien d'évitement, en-tête ordinateur, barre du haut et du bas mobiles
        $this->assertSelectorExists('a.skip[href="#contenu"]');
        $this->assertSelectorExists('main#contenu');
        $this->assertSelectorExists('header#entete .entete__liens');
        $this->assertSelectorExists('#mobileHaut');
        $this->assertCount(5, $crawler->filter('nav.barre-bas > a, nav.barre-bas > button'));
        $this->assertSelectorExists('nav.barre-bas a.centre[href="/box"]');

        // Page courante signalée (jamais par la couleur seule : attribut aria-current)
        $this->assertSelectorTextContains('.entete__liens a[aria-current="page"]', 'Contactez-nous');

        // Panier : deux déclencheurs (ordinateur et barre du bas), pastille masquée tant que le panier est vide
        $this->assertCount(2, $crawler->filter('[data-ouvre-panier]'));
        $this->assertCount(2, $crawler->filter('.js-compteur[hidden]'));

        // Non connecté : lien de connexion, aucun menu de compte
        $this->assertSelectorExists('.entete__outils a[href="/login"]');
        $this->assertSelectorNotExists('#panneauCompte');

        // Recherche : liste des cookies au format JSON (nom, prix, photo), formulaires vers la liste
        $json = json_decode($crawler->filter('#donneesRecherche')->text(), true);
        $this->assertIsArray($json);
        foreach ($json as $p) {
            $this->assertArrayHasKey('nom', $p);
            $this->assertStringEndsWith('€', $p['prix']);
        }
        $this->assertCount(2, $crawler->filter('form[role="search"][action="/produits"] input[name="q"]'));
    }

    public function testAnnonceEtBandeauCookies(): void
    {
        $client = static::createClient();
        $client->request('GET', '/contact');

        // Annonce : seuil de livraison offerte lu dans les Paramètres, fermable
        $this->assertSelectorTextContains('.annonce', 'Livraison offerte dès');
        $this->assertSelectorExists('.annonce [data-annonce-fermer]');
        // Bandeau d'information sur les cookies : un seul bouton
        $this->assertSelectorExists('#cookie-banner.bandeau-cookies');
        $this->assertSelectorCount(1, '#cookie-banner button');
    }
}
