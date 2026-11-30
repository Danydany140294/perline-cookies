<?php

namespace App\Tests\Demo;

use App\Demo\DonneesDemo;
use PHPUnit\Framework\TestCase;

/** Démonstration : chaque box toute prête contient exactement 12 cookies, tous présents dans la gamme. */
class BoxesDouzeCookiesTest extends TestCase
{
    public function testChaqueBoxContientDouzeCookiesDeLaGamme(): void
    {
        $gamme = array_keys(DonneesDemo::COOKIES);
        $this->assertCount(5, DonneesDemo::BOXES);
        foreach (DonneesDemo::BOXES as $nom => [, , $description, $recette]) {
            $this->assertSame(12, array_sum($recette), $nom);
            foreach (array_keys($recette) as $cookie) {
                $this->assertContains($cookie, $gamme, $nom . ' : ' . $cookie);
            }
            $this->assertStringNotContainsStringIgnoringCase('six cookies', $description, $nom);
        }
    }
}
