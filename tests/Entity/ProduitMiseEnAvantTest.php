<?php

namespace App\Tests\Entity;

use App\Entity\Produit;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** Lot 14 : « Mettre à la une ». Faux par défaut, ordre facultatif entre 0 et 999. */
class ProduitMiseEnAvantTest extends TestCase
{
    public function testRienNEstMisEnAvantParDefaut(): void
    {
        $p = new Produit();

        $this->assertFalse($p->isMisEnAvant());
        $this->assertNull($p->getOrdreMiseEnAvant());
    }

    public function testLaCaseSeCocheEtSeDecoche(): void
    {
        $p = (new Produit())->setMisEnAvant(true);
        $this->assertTrue($p->isMisEnAvant());

        $this->assertFalse($p->setMisEnAvant(false)->isMisEnAvant());
        $this->assertFalse($p->setMisEnAvant(null)->isMisEnAvant(), 'EasyAdmin envoie null pour une case décochée');
    }

    /** @dataProvider ordres */
    public function testOrdreEntreZeroEtNeufCentQuatreVingtDixNeuf(?int $ordre, bool $valide): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $p = (new Produit())->setOrdreMiseEnAvant($ordre);

        $chemins = array_map(static fn ($v): string => $v->getPropertyPath(), iterator_to_array($validateur->validateProperty($p, 'ordreMiseEnAvant')));

        $this->assertSame($valide, [] === $chemins);
    }

    public static function ordres(): iterable
    {
        yield 'vide' => [null, true];
        yield 'zéro' => [0, true];
        yield 'maximum' => [999, true];
        yield 'négatif' => [-1, false];
        yield 'trop grand' => [1000, false];
    }
}
