<?php

namespace App\Tests\Entity;

use App\Entity\JournalAdmin;
use PHPUnit\Framework\TestCase;

/** Le journal affiche des dates lisibles, y compris pour les lignes déjà enregistrées au format brut. */
class JournalAdminLisibleTest extends TestCase
{
    private function resume(array $avant, array $apres): string
    {
        return (new JournalAdmin('admin@exemple.invalid', JournalAdmin::ACTION_MODIFICATION, 'Produit', 1, 'Cookie', $avant, $apres))->getResume();
    }

    public function testLAncienFormatBrutDevientUneDateLisible(): void
    {
        $brut = ['date' => '2026-12-03 00:00:00.000000', 'timezone' => 'Europe/Paris', 'timezone_type' => 3];

        $resume = $this->resume(['Nouveauté jusqu\'au' => null], ['Nouveauté jusqu\'au' => $brut]);

        $this->assertSame('Nouveauté jusqu\'au : — → 3 déc. 2026', $resume);
        $this->assertStringNotContainsString('Europe/Paris', $resume);
    }

    public function testLeNouveauFormatEtLHeure(): void
    {
        $this->assertStringContainsString('3 déc. 2026', $this->resume(['Disponible du' => '2026-12-03'], ['Disponible du' => null]));
        $this->assertStringContainsString('3 déc. 2026 à 14:30', $this->resume([], ['Publiée le' => '2026-12-03 14:30']));
    }

    public function testLesAutresValeursNeSontPasModifiees(): void
    {
        $resume = $this->resume(['Prix' => 4.5, 'Actif' => true, 'Allergènes' => ['gluten', 'lait']], ['Prix' => 5.2, 'Actif' => false, 'Allergènes' => []]);

        $this->assertStringContainsString('Prix : 4.5 → 5.2', $resume);
        $this->assertStringContainsString('Actif : oui → non', $resume);
        $this->assertStringContainsString('gluten, lait', $resume);
    }
}
