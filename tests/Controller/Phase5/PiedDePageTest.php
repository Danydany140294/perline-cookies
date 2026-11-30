<?php

namespace App\Tests\Controller\Phase5;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Phase 5 : pied de page (liens réels, réseaux lus dans les Paramètres, rubriques repliables accessibles). */
class PiedDePageTest extends WebTestCase
{
    public function testLiensEtRubriques(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/contact');
        $this->assertResponseIsSuccessful();

        $pied = $crawler->filter('footer.perline-footer');
        $this->assertCount(1, $pied);
        foreach (['/produits', '/box', '/contact', '/login', '/mentions-legales', '/conditions-generales-de-vente', '/politique-de-confidentialite', '/gestion-des-cookies'] as $lien) {
            $this->assertCount(1, $pied->filter('a[href="' . $lien . '"]'), 'lien ' . $lien);
        }
        // Aucun lien mort ni lien générique vers un réseau social
        $this->assertCount(0, $pied->filter('a[href="#"]'));
        $this->assertCount(0, $pied->filter('a[href="https://instagram.com"], a[href="https://tiktok.com"]'));

        // Rubriques repliables : chaque bouton désigne la liste qu'il ouvre
        $pied->filter('button.footer-toggle')->each(function ($b) use ($pied): void {
            $id = $b->attr('aria-controls');
            $this->assertNotEmpty($id);
            $this->assertCount(1, $pied->filter('#' . $id));
            $this->assertSame('false', $b->attr('aria-expanded'));
        });
    }

    public function testReseauxMasquesSansAdresse(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/contact');
        $socials = $crawler->filter('footer .footer-socials');
        // Paramètres par défaut : aucune adresse => bloc masqué, aucune icône
        $this->assertNotNull($socials->attr('hidden'));
        $this->assertCount(0, $socials->filter('a'));
    }
}
