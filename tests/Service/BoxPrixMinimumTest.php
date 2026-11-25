<?php

namespace App\Tests\Service;

use App\Entity\Box;
use PHPUnit\Framework\TestCase;

/** Lot 1 : le prix « dès » d'une box personnalisable est le plus bas des prix par taille, jamais le champ « prix » (ignoré). */
class BoxPrixMinimumTest extends TestCase
{
    private function box(?float $p6, ?float $p12, ?float $p24, float $base = 19.9): Box
    {
        return (new Box())->setType('personnalisable')->setPrix($base)->setPrix6($p6)->setPrix12($p12)->setPrix24($p24);
    }

    public function testLePrixMinimumEstLePlusBasDesTroisTailles(): void
    {
        $this->assertSame(12.99, $this->box(12.99, 19.99, 29.99)->getPrixMinimum());
    }

    public function testLePrixDeBaseNEstJamaisUtilise(): void
    {
        $this->assertSame(25.0, $this->box(null, 25.0, 30.0, 5.0)->getPrixMinimum());
        $this->assertNull($this->box(null, null, null, 19.9)->getPrixMinimum(), 'Sans prix par taille, pas de « dès » : aucun repli sur le prix de base.');
    }

    public function testUnPrixNulOuNegatifEstIgnore(): void
    {
        $this->assertSame(19.99, $this->box(0.0, 19.99, 29.99)->getPrixMinimum());
        $this->assertSame(29.99, $this->box(-1.0, 0.0, 29.99)->getPrixMinimum());
    }

    public function testUneSeuleTailleSuffit(): void
    {
        $this->assertSame(29.99, $this->box(null, null, 29.99)->getPrixMinimum());
    }
}
