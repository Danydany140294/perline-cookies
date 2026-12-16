<?php

namespace App\Tests\Controller\Pages;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Pied de page (liens réels, réseaux lus dans les Paramètres, rubriques repliables accessibles). */
class PiedDePageTest extends WebTestCase
{
    public function testLiensEtRubriques(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/contact');
        $this->assertResponseIsSuccessful();

        $pied = $crawler->filter('footer.perline-footer');
        $this->assertCount(1, $pied);
        // Ordinateur et tablette : toutes les rubriques (le bloc mobile compact est à part)
        $complet = $pied->filter('.footer-inner');
        foreach (['/produits', '/box', '/contact', '/login', '/mentions-legales', '/conditions-generales-de-vente', '/politique-de-confidentialite', '/gestion-des-cookies'] as $lien) {
            $this->assertCount(1, $complet->filter('a[href="'.$lien.'"]'), 'lien '.$lien);
        }
        // Le lien « Nos Box » mène à la page des boxes (il pointait autrefois vers « # »)
        $nosBox = $complet->filter('a:contains("Nos Box")');
        $this->assertCount(1, $nosBox);
        $this->assertSame('/box', $nosBox->attr('href'));

        // Mobile : pied compact, exactement le logo, les 4 liens légaux et Contact, dans cet ordre
        $mobile = $pied->filter('.footer-mobile');
        $this->assertCount(1, $mobile);
        $this->assertSame(['/', '/mentions-legales', '/conditions-generales-de-vente', '/politique-de-confidentialite', '/gestion-des-cookies', '/contact'], $mobile->filter('a')->each(fn ($a) => $a->attr('href')));
        $this->assertSame(['Mentions', 'CGV', 'Confidentialité', 'Cookies'], $mobile->filter('.footer-mobile__legal a')->each(fn ($a) => trim($a->text())));
        $this->assertStringContainsString('© '.date('Y').' Perline Cookies', $mobile->filter('.footer-mobile__bas')->text());
        // Aucun lien mort ni lien générique vers un réseau social
        $this->assertCount(0, $pied->filter('a[href="#"]'));
        $this->assertCount(0, $pied->filter('a[href="https://instagram.com"], a[href="https://tiktok.com"]'));

        // Rubriques repliables : chaque bouton désigne la liste qu'il ouvre
        $pied->filter('button.footer-toggle')->each(function ($b) use ($pied): void {
            $id = $b->attr('aria-controls');
            $this->assertNotEmpty($id);
            $this->assertCount(1, $pied->filter('#'.$id));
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
