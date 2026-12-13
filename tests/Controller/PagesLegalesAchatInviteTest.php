<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Plan n° 139 : les pages légales suivent ce que le site fait vraiment. La commande sans compte n'y est décrite
 * que si elle est proposée ; aucun service tiers de polices ou de scripts n'est plus annoncé (tout est servi par
 * le site, sauf le script de Stripe sur la page de paiement).
 */
class PagesLegalesAchatInviteTest extends WebTestCase
{
    private ?string $avant = null;

    protected function tearDown(): void
    {
        if ($this->avant === null) {
            unset($_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'], $_ENV['BOUTIQUE_FONCTION_ACHAT_INVITE']);
        } else {
            $_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $_ENV['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $this->avant;
        }
        parent::tearDown();
    }

    /** @return array{0: string, 1: string} textes des CGV et de la politique de confidentialité */
    private function pages(bool $achatInvite): array
    {
        $this->avant = $_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'] ?? null;
        $_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $_ENV['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $achatInvite ? '1' : '0';
        $client = static::createClient();
        $textes = [];
        foreach (['/conditions-generales-de-vente', '/politique-de-confidentialite'] as $page) {
            $client->request('GET', $page);
            $this->assertResponseIsSuccessful();
            $textes[] = (string) preg_replace('/\s+/', ' ', $client->getCrawler()->filter('main, body')->first()->text());
        }

        return [$textes[0], $textes[1]];
    }

    public function testSansAchatInviteLeCompteResteObligatoire(): void
    {
        [$cgv, $confidentialite] = $this->pages(false);
        $this->assertStringContainsString('La commande nécessite un compte client', $cgv);
        $this->assertStringNotContainsString('sans compte', $cgv);
        $this->assertStringNotContainsString('Commande sans compte', $confidentialite);
    }

    public function testAvecAchatInviteLesPagesLeDecrivent(): void
    {
        [$cgv, $confidentialite] = $this->pages(true);
        $this->assertStringContainsString('ou sans compte, en indiquant une adresse e-mail valide', $cgv);
        $this->assertStringContainsString('Pour une commande sans compte, la facture et les avoirs sont envoyés par e-mail', $cgv);
        $this->assertStringContainsString('Commande sans compte :', $confidentialite);
        $this->assertStringContainsString('expire au bout de 60 jours', $confidentialite);
    }

    public function testPlusAucunServiceTiersDePolicesAnnonce(): void
    {
        [, $confidentialite] = $this->pages(false);
        foreach (['Google Fonts', 'cdnjs', 'jsDelivr', 'Tailwind'] as $tiers) {
            $this->assertStringNotContainsString($tiers, $confidentialite);
        }
        $this->assertStringContainsString('js.stripe.com', $confidentialite);
    }
}
