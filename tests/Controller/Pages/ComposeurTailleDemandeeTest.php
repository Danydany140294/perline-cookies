<?php

namespace App\Tests\Controller\Pages;

use App\Controller\BoxController;
use App\Entity\Box;
use PHPUnit\Framework\TestCase;

/** Lien /box?taille=N#composer : le composeur s'ouvre sur la taille N si elle est valide et a un prix, sinon rien ne change. */
class ComposeurTailleDemandeeTest extends TestCase
{
    public function testTailleDemandeeAuComposeur(): void
    {
        $box = (new Box())->setNom('Box à composer')->setType('personnalisable')->setPrix6(12.99)->setPrix12(19.99)->setPrix24(null);
        $this->assertSame(6, BoxController::tailleDemandee('6', $box));
        $this->assertSame(12, BoxController::tailleDemandee('12', $box));
        // taille sans prix, inconnue, mal formée ou absente : comportement par défaut du composeur
        foreach (['24', '7', '0', '', '12abc', ' 12', '012', null, ['12']] as $valeur) {
            $this->assertNull(BoxController::tailleDemandee($valeur, $box), var_export($valeur, true));
        }
        $this->assertNull(BoxController::tailleDemandee('12', null));
    }
}
