<?php

namespace App\Tests\Portabilite;

use App\Command\VerifierProductionCommand;
use PHPUnit\Framework\TestCase;

/** La vérification refuse une limite de tentatives désactivée ou trop permissive, pas le simple fait qu'elle soit définie. */
class VerifierProductionTest extends TestCase
{
    /** @dataProvider limites */
    public function testLimiteDeConnexion(int $valeur, bool $acceptee): void
    {
        $this->assertSame($acceptee, VerifierProductionCommand::limiteAcceptable($valeur, VerifierProductionCommand::LOGIN_MAX));
    }

    public static function limites(): iterable
    {
        yield 'désactivée (0)' => [0, false];
        yield 'négative' => [-1, false];
        yield 'stricte (1)' => [1, true];
        yield 'défaut (5)' => [5, true];
        yield 'définie à 8 : acceptée' => [8, true];
        yield 'maximum (10)' => [10, true];
        yield 'trop permissive (11)' => [11, false];
        yield 'valeur des tests de bout en bout (1000)' => [1000, false];
    }
}
