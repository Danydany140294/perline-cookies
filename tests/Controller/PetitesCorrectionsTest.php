<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Petites corrections de la nuit du 24 au 25 novembre : lien « Nos Box » du pied de page, logo PNG pour les e-mails. */
class PetitesCorrectionsTest extends WebTestCase
{
    public function testLeLienNosBoxDuPiedDePageMeneAlaPageDesBoxes(): void
    {
        $client = static::createClient();
        $client->request('GET', '/mentions-legales');

        $this->assertResponseIsSuccessful();
        $liens = $client->getCrawler()->filter('footer.perline-footer a:contains("Nos Box")');
        $this->assertCount(1, $liens);
        $this->assertSame('/box', $liens->attr('href'), 'Le lien « Nos Box » du pied de page ne doit plus pointer vers « # ».');
    }

    /** @return iterable<string, array{string, int}> */
    public static function logosPng(): iterable
    {
        yield 'logo 240 px' => ['perline-email-240.png', 240];
        yield 'logo 480 px' => ['perline-email-480.png', 480];
    }

    /** @dataProvider logosPng */
    public function testLeLogoPngPourLesEmailsExisteEtEstUnVraiPng(string $fichier, int $largeur): void
    {
        $chemin = \dirname(__DIR__, 2) . '/public/asset/' . $fichier;
        $this->assertFileExists($chemin);
        $contenu = (string) file_get_contents($chemin);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($contenu, 0, 8), 'Signature PNG attendue.');
        [$l, $h] = getimagesize($chemin) ?: [0, 0];
        $this->assertSame($largeur, $l);
        $this->assertGreaterThan(0, $h);
        $this->assertLessThan(250 * 1024, \strlen($contenu), 'Le logo des e-mails doit rester léger.');
    }
}
