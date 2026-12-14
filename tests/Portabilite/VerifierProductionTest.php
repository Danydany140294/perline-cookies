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

    public function testLimitesDuPanierEtDuPaiementParDefautAccepteesValeurE2ERefusee(): void
    {
        $this->assertTrue(VerifierProductionCommand::limiteAcceptable(60, VerifierProductionCommand::PANIER_MAX));
        $this->assertTrue(VerifierProductionCommand::limiteAcceptable(10, VerifierProductionCommand::PAIEMENT_SESSION_MAX));
        $this->assertFalse(VerifierProductionCommand::limiteAcceptable(1000, VerifierProductionCommand::PANIER_MAX));
        $this->assertFalse(VerifierProductionCommand::limiteAcceptable(1000, VerifierProductionCommand::PAIEMENT_SESSION_MAX));
        $this->assertFalse(VerifierProductionCommand::limiteAcceptable(0, VerifierProductionCommand::PANIER_MAX));
    }

    /** @dataProvider adresses */
    public function testAdresseDuSite(string $adresse, bool $acceptee): void
    {
        $this->assertSame($acceptee, VerifierProductionCommand::adresseSiteAcceptable($adresse));
    }

    public static function adresses(): iterable
    {
        yield 'vide' => ['', false];
        yield 'espaces seulement' => ['   ', false];
        yield 'localhost (valeur par défaut)' => ['http://localhost', false];
        yield 'localhost en HTTPS' => ['https://localhost', false];
        yield 'LOCALHOST en majuscules' => ['https://LOCALHOST:8443', false];
        yield 'sans HTTPS' => ['http://perlinecookies.com', false];
        yield 'sans protocole' => ['perlinecookies.com', false];
        yield 'vraie adresse' => ['https://perlinecookies.com', true];
        yield 'vraie adresse avec www' => ['https://www.perlinecookies.com', true];
    }
}
