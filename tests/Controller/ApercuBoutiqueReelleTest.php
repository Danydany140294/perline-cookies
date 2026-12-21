<?php

namespace App\Tests\Controller;

use App\Service\IdentiteBoutique;
use App\Tests\Support\AvecMiseEnService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Aperçu boutique réelle » : pour l'administrateur principal seulement, le bandeau de démonstration disparaît ; tout le
 * reste ne bouge pas (non-indexation, paiement en test, rien en base) et aucun autre visiteur n'est touché (pages en
 * Cache-Control private, no-store). L'aperçu s'arrête à la déconnexion.
 */
final class ApercuBoutiqueReelleTest extends WebTestCase
{
    use AvecMiseEnService;

    protected function tearDown(): void
    {
        $this->nettoyerMiseEnService();
        parent::tearDown();
    }

    private function demarrerApercu(?KernelBrowser $client = null): KernelBrowser
    {
        $client ??= static::createClient();
        $client->loginUser($this->creerAdminPrincipal());
        $crawler = $client->request('GET', '/admin/mise-en-service');
        $client->submit($crawler->filter('#demarrer-apercu')->form());
        $this->assertResponseRedirects('/');

        return $client;
    }

    public function testSansApercuLeBandeauEstLa(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerAdminPrincipal());
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
        $this->assertSelectorNotExists('#apercuReel');
    }

    public function testApercuMasqueLeBandeauPourLAdministrateurPrincipalSeulement(): void
    {
        $client = static::createClient();
        $parametresAvant = $this->compter('SELECT COUNT(*) FROM parametre_boutique');
        $journalAvant = $this->compter('SELECT COUNT(*) FROM journal_admin');
        $this->demarrerApercu($client);

        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.bandeau-demo');
        $this->assertSelectorExists('#apercuReel');
        $this->assertSelectorTextContains('#apercuReel', 'Aperçu, démo active');
        $this->assertSelectorExists('#apercuReel button[type="submit"]');
        $reponse = $client->getResponse();
        $this->assertStringContainsString('private', (string) $reponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $reponse->headers->get('Cache-Control'));
        // Toujours non indexé : le mode réel n'est qu'affiché
        $this->assertSame('noindex, nofollow', $reponse->headers->get('X-Robots-Tag'));

        // Comptes de démonstration et textes de démonstration de la page de connexion : masqués pour lui aussi
        $client->request('GET', '/produits');
        $this->assertSelectorNotExists('.bandeau-demo');

        // Rien n'est écrit en base : ni le mode, ni le journal
        $this->assertSame($parametresAvant, $this->compter('SELECT COUNT(*) FROM parametre_boutique'));
        $this->assertSame($journalAvant, $this->compter('SELECT COUNT(*) FROM journal_admin'));
        $this->assertSame(0, $this->compter("SELECT COUNT(*) FROM parametre_boutique WHERE cle = 'boutique.mode_demo'"));

        // Le site reste en démonstration pour le PHP : paiement Stripe en test, garde de la démo, remise à neuf
        $this->assertTrue(static::getContainer()->get(IdentiteBoutique::class)->modeDemo());
        $client->request('GET', '/admin/mise-en-service');
        $this->assertSelectorTextContains('#mode-actuel', 'Démonstration');
        $this->assertSelectorExists('#arreter-apercu');
        $this->assertSelectorTextContains('[data-point="stripe_cles"]', 'clé secrète : sk_test');
    }

    public function testUnAutreVisiteurVoitToujoursLaDemonstration(): void
    {
        $client = $this->demarrerApercu();
        $client->request('GET', '/');
        $this->assertSelectorNotExists('.bandeau-demo');

        // Un second navigateur, anonyme (sans les cookies de l'administrateur) : bandeau, pas de badge
        $cookies = $client->getCookieJar()->all();
        $client->getCookieJar()->clear();
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
        $this->assertSelectorNotExists('#apercuReel');
        $this->assertStringNotContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));

        // Pendant ce temps, l'administrateur principal est toujours en aperçu
        foreach ($cookies as $cookie) {
            $client->getCookieJar()->set($cookie);
        }
        $client->request('GET', '/');
        $this->assertSelectorNotExists('.bandeau-demo');
        $this->assertSelectorExists('#apercuReel');
    }

    public function testUnCookieDeSessionAjouteALaMainNeSuffitPas(): void
    {
        // Le seul « drapeau » est dans la session serveur : un visiteur qui pose un cookie au hasard ne change rien
        $client = static::createClient();
        $this->creerAdminPrincipal();
        $client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('mise_en_service_apercu_reel', '1'));
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
    }

    public function testApercuIgnoreSiLUtilisateurNEstPlusLAdministrateurPrincipal(): void
    {
        $client = $this->demarrerApercu();
        // La variable désigne désormais quelqu'un d'autre : la même session n'a plus d'aperçu
        $this->definirVariable('BOUTIQUE_ADMIN_PRINCIPAL', 'quelqu-un-d-autre@exemple.invalid');
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
        $this->assertSelectorNotExists('#apercuReel');

        // Et l'oubli est définitif : redevenu principal, il doit relancer l'aperçu
        $this->restaurerVariables();
        $this->creerAdminPrincipal();
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
    }

    public function testFinALaDeconnexion(): void
    {
        $client = $this->demarrerApercu();
        $crawler = $client->request('GET', '/');
        $this->assertSelectorNotExists('.bandeau-demo');

        $client->click($crawler->filter('a[href*="/logout"]')->first()->link());
        $client->followRedirect();
        $this->assertSelectorExists('.bandeau-demo');
        $this->assertSelectorNotExists('#apercuReel');
    }

    public function testArreterDepuisLeBadgeRevientALaPage(): void
    {
        $client = $this->demarrerApercu();
        $crawler = $client->request('GET', '/produits');
        $client->submit($crawler->filter('#apercuReel form')->form());
        $this->assertResponseRedirects('/produits');
        $client->followRedirect();
        $this->assertSelectorExists('.bandeau-demo');
        $this->assertSelectorNotExists('#apercuReel');
    }

    public function testDemarrageSansJetonRefuse(): void
    {
        $client = static::createClient();
        $client->loginUser($this->creerAdminPrincipal());
        $client->request('POST', '/admin/mise-en-service/apercu', ['action' => 'demarrer', '_token' => 'faux']);
        $this->assertResponseRedirects('/admin/mise-en-service');
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
    }
}
