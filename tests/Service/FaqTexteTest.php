<?php

namespace App\Tests\Service;

use App\Service\FaqTexte;
use PHPUnit\Framework\TestCase;

/** Lot 8 : réponses de FAQ avec gras et liens, nettoyage strict. */
class FaqTexteTest extends TestCase
{
    private function html(string $t): string
    {
        return (new FaqTexte())->versHtml($t);
    }

    public function testGrasEtSautsDeLigne(): void
    {
        $this->assertSame('Un <strong>bon</strong> cookie<br>' . "\n" . 'ligne 2', $this->html("Un **bon** cookie\nligne 2"));
    }

    public function testLiensHttpsEtInternesAutorises(): void
    {
        $this->assertSame('<a href="https://exemple.fr/a?b=1&amp;c=2" rel="noopener noreferrer">ici</a>', $this->html('[ici](https://exemple.fr/a?b=1&c=2)'));
        $this->assertSame('<a href="/contact" rel="noopener noreferrer">nous écrire</a>', $this->html('[nous écrire](/contact)'));
    }

    /** @dataProvider liensRefuses */
    public function testLiensDangereuxRestentDuTexte(string $entree): void
    {
        $sortie = $this->html($entree);

        $this->assertStringNotContainsString('<a ', $sortie);
        $this->assertStringNotContainsString('href=', $sortie);
    }

    public static function liensRefuses(): iterable
    {
        yield 'javascript' => ['[x](javascript:alert(1))'];
        yield 'http simple' => ['[x](http://exemple.fr)'];
        yield 'sans schéma' => ['[x](//exemple.fr)'];
        yield 'data' => ['[x](data:text/html;base64,AAAA)'];
        yield 'guillemet' => ['[x](https://a.fr/"onmouseover="alert(1))'];
        yield 'antislash' => ['[x](/\exemple.fr)'];
    }

    public function testToutesLesBalisesSaisiesSontEchappees(): void
    {
        $sortie = $this->html('<script>alert(1)</script> <img src=x onerror=alert(1)> <b>gras</b> <a href="https://x.fr">lien</a>');

        $this->assertStringNotContainsString('<script', $sortie);
        $this->assertStringNotContainsString('<img', $sortie);
        $this->assertStringNotContainsString('<b>', $sortie);
        $this->assertStringNotContainsString('<a ', $sortie);
        $this->assertStringContainsString('&lt;script&gt;', $sortie);
    }

    public function testBaliseDansLeTexteDuLienEtGrasDansUnLien(): void
    {
        $sortie = $this->html('[<i>x</i> **fort**](https://exemple.fr)');

        $this->assertSame('<a href="https://exemple.fr" rel="noopener noreferrer">&lt;i&gt;x&lt;/i&gt; <strong>fort</strong></a>', $sortie);
    }
}
