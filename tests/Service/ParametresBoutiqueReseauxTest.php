<?php

namespace App\Tests\Service;

use App\Service\ParametresBoutique as P;
use PHPUnit\Framework\TestCase;

/** Réseaux sociaux : adresses facultatives lues dans les paramètres (marque blanche), vides par défaut : aucune adresse inventée. */
class ParametresBoutiqueReseauxTest extends TestCase
{
    public function testLesAdressesDesReseauxSontDesChampsFacultatifsVidesParDefaut(): void
    {
        foreach (['boutique.instagram_url', 'boutique.tiktok_url'] as $cle) {
            $this->assertArrayHasKey($cle, P::CHAMPS);
            $this->assertSame(P::TYPE_URL, P::CHAMPS[$cle]['type']);
            $this->assertArrayNotHasKey('requis', P::CHAMPS[$cle], 'une adresse vide masque simplement l\'icône');
        }
        $parametres = new P(null, ['instagram_url' => '', 'tiktok_url' => '']);
        $this->assertSame('', $parametres->valeursParDefaut()['boutique.instagram_url']);
        $this->assertSame('', $parametres->boutique()['tiktok_url']);
    }
}
