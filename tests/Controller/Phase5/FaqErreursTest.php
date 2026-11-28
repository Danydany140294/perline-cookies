<?php

namespace App\Tests\Controller\Phase5;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;

/** Phase 5 : FAQ (entrées de l'administration) et pages d'erreur au nouveau style, sans information technique. */
class FaqErreursTest extends WebTestCase
{
    public function testFaq(): void
    {
        $client = static::createClient();
        $client->request('GET', '/faq');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Questions');
        $this->assertSelectorExists('.faq-contact a[href="/contact"]');
        $this->assertStringNotContainsString('tailwind.css', (string) $client->getResponse()->getContent());
    }

    public function testPagesDErreur(): void
    {
        $client = static::createClient();
        $twig = static::getContainer()->get(Environment::class);
        $client->request('GET', '/'); // initialise la requête (chemins, session) pour le rendu des gabarits

        // 500 : page autonome, sans la barre (qui lit la base), sans détail technique ni nom de marque en dur
        $html = $twig->render('@Twig/Exception/error500.html.twig', ['status_code' => 500, 'status_text' => '', 'exception' => null]);
        $this->assertStringNotContainsString('id="entete"', $html);
        $this->assertStringNotContainsString('Exception', $html);
        $this->assertStringContainsString('Un petit <em>souci</em>', $html);
    }

    public function testVraie404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/page-qui-n-existe-pas');
        $this->assertResponseStatusCodeSame(404);
    }
}
