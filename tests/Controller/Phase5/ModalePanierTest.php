<?php

namespace App\Tests\Controller\Phase5;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Phase 5 : fenêtre du panier présente sur chaque page (contenu lu sur /panier/api). */
class ModalePanierTest extends WebTestCase
{
    public function testFenetreDuPanier(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');
        $this->assertResponseIsSuccessful();

        $dlg = $crawler->filter('dialog#panierComplet');
        $this->assertCount(1, $dlg);
        $this->assertSame('titrePanierComplet', $dlg->attr('aria-labelledby'));
        // États : chargement, contenu, vide, erreur ; passage au paiement ; plus de fenêtre de l'ancien site
        foreach (['#mpChargement', '#mpCorps', '#mpVide', '#mpErreur', '#mpLignes', '#deliveryEstimate'] as $id) {
            $this->assertCount(1, $dlg->filter($id), $id);
        }
        $this->assertSame('/paiement', $dlg->filter('#mpPayer')->attr('href'));
        $this->assertSelectorNotExists('#modalPanier');
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringNotContainsString('modal_panier.js', $html);
        $this->assertStringContainsString('js/site/panier.js', $html);

        // L'API lue par la fenêtre répond (panier vide d'un visiteur)
        $client->request('GET', '/panier/api');
        $d = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertTrue($d['success']);
        $this->assertArrayHasKey('items', $d);
    }
}
