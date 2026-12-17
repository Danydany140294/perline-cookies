<?php

namespace App\Tests\Controller\Pages;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Contactez-nous et pages légales au nouveau design, sans l'ancien style. */
class ContactLegalTest extends WebTestCase
{
    public function testContactMemesChampsEtErreurs(): void
    {
        // Adresse IP propre au test : la limite de débit du formulaire ne dépend pas des autres tests
        $client = static::createClient([], ['REMOTE_ADDR' => '10.9.'.random_int(1, 250).'.'.random_int(1, 250)]);
        $crawler = $client->request('GET', '/contact');
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('form#formContact');
        foreach (['nom', 'email', 'sujet', 'message', 'site_web', '_token'] as $champ) {
            $this->assertGreaterThanOrEqual(1, $form->filter('[name$="['.$champ.']"]')->count(), $champ);
        }
        $this->assertCount(1, $crawler->filter('main')); // plus de <main> imbriqué
        $client->submit($form->form());
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('.champ.est-erreur .erreur-champ');
        $this->assertStringNotContainsString('tailwind.css', (string) $client->getResponse()->getContent());
    }

    public function testPagesLegales(): void
    {
        $client = static::createClient();
        foreach (['/mentions-legales', '/conditions-generales-de-vente', '/politique-de-confidentialite', '/gestion-des-cookies'] as $url) {
            $crawler = $client->request('GET', $url);
            $this->assertResponseIsSuccessful();
            $this->assertCount(4, $crawler->filter('.legal-nav a'));
            $this->assertCount(1, $crawler->filter('.legal-nav a[aria-current="page"]'));
            $html = (string) $client->getResponse()->getContent();
            $this->assertStringNotContainsString('material-symbols', $html, $url);
            $this->assertStringNotContainsString('tailwind.css', $html, $url);
        }

        // crédit de la photo libre de droits de « Notre histoire »
        $crawler = $client->request('GET', '/mentions-legales');
        $this->assertStringContainsString('Photo : Ali Dashti sur Pexels', $crawler->filter('main')->text());
    }
}
