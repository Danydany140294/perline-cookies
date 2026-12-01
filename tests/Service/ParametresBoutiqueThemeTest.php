<?php

namespace App\Tests\Service;

use App\Service\ParametresBoutique as P;
use PHPUnit\Framework\TestCase;

/** Thème du site (finitions) : un seul réglage, toujours une valeur connue, un fichier de style par thème autre que « perline ». */
class ParametresBoutiqueThemeTest extends TestCase
{
    public function testLeThemeEstUnChoixFermeDansLeGroupeApparence(): void
    {
        $champ = P::CHAMPS['boutique.theme'];
        $this->assertSame('Apparence', $champ['groupe']);
        $this->assertSame(P::TYPE_CHOIX, $champ['type']);
        $this->assertSame(P::THEMES, $champ['choix']);
        $this->assertArrayHasKey('perline', P::THEMES);
        $this->assertArrayHasKey('pistache', P::THEMES);
    }

    public function testParDefautPerlineEtUneValeurInconnueRetombeSurPerline(): void
    {
        $this->assertSame('perline', (new P(null, ['theme' => 'perline']))->theme());
        $this->assertSame('pistache', (new P(null, ['theme' => 'pistache']))->theme());
        $this->assertSame('perline', (new P(null, ['theme' => '../../secret']))->theme(), 'jamais un chemin de fichier arbitraire');
        $this->assertSame('perline', (new P(null, []))->theme());
    }

    public function testChaqueThemeAutreQuePerlineASonFichierDeStyle(): void
    {
        $racine = dirname(__DIR__, 2);
        foreach (array_keys(P::THEMES) as $theme) {
            if ('perline' === $theme) {
                continue;
            }
            $fichier = $racine . '/public/css/site/themes/' . $theme . '.css';
            $this->assertFileExists($fichier);
            $this->assertStringContainsString('html[data-theme="' . $theme . '"]', (string) file_get_contents($fichier));
        }
        $gabarit = (string) file_get_contents($racine . '/templates/base.html.twig');
        $this->assertStringContainsString('data-theme="{{ theme }}"', $gabarit);
        $this->assertStringContainsString("css/site/themes/' ~ theme ~ '.css", $gabarit);
    }
}
