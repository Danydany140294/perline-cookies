<?php

namespace App\Tests\Security;

use App\Security\GardeDemo;
use PHPUnit\Framework\TestCase;

/** Règle « inscription fermée en mode démo » : la démo publique ne collecte aucune donnée réelle (RGPD). */
final class GardeDemoTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function routesInscription(): iterable
    {
        yield "page d'inscription" => ['app_register'];
        yield 'création de compte au paiement' => ['app_paiement_creer_compte'];
        yield 'jeton de création de compte au paiement' => ['app_paiement_creer_compte_jeton'];
        yield 'commande sans compte (achat invité)' => ['app_paiement_invite'];
    }

    /** @dataProvider routesInscription */
    public function testInscriptionFermeeEnModeDemo(string $route): void
    {
        self::assertTrue(GardeDemo::inscriptionFermee($route, true, false));
    }

    /** @dataProvider routesInscription */
    public function testInscriptionOuverteHorsModeDemo(string $route): void
    {
        self::assertFalse(GardeDemo::inscriptionFermee($route, false, false));
    }

    /** @dataProvider routesInscription */
    public function testInscriptionRouverteParLesTestsDeBoutEnBout(string $route): void
    {
        self::assertFalse(GardeDemo::inscriptionFermee($route, true, true));
    }

    public function testLesAutresPagesRestentAccessiblesEnModeDemo(): void
    {
        foreach (['app_login', 'app_contact', 'app_paiement', 'app_compte_mot_de_passe'] as $route) {
            self::assertFalse(GardeDemo::inscriptionFermee($route, true, false), $route);
        }
    }
}
