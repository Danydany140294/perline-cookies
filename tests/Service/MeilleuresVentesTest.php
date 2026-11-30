<?php

namespace App\Tests\Service;

use App\Entity\Produit;
use App\Service\MeilleuresVentes;
use PHPUnit\Framework\TestCase;

/** Carrousel « mis en avant » : meilleures ventes calculées sur de vraies ventes, masquées sinon. */
class MeilleuresVentesTest extends TestCase
{
    /** @return list<Produit> */
    private function produits(int $n): array
    {
        $liste = [];
        for ($i = 1; $i <= $n; ++$i) {
            $p = new Produit();
            (new \ReflectionProperty(Produit::class, 'id'))->setValue($p, $i);
            $liste[] = $p;
        }

        return $liste;
    }

    public function testLesVentesEnRetraitComptentLesCommandesAbandonneesNon(): void
    {
        $retenus = MeilleuresVentes::STATUTS_RETENUS;

        $this->assertContains(\App\Enum\CommandeStatut::PRETE_A_RETIRER, $retenus);
        $this->assertContains(\App\Enum\CommandeStatut::RETIREE, $retenus);
        foreach ([\App\Enum\CommandeStatut::EN_ATTENTE, \App\Enum\CommandeStatut::ANNULEE, \App\Enum\CommandeStatut::REMBOURSEE, \App\Enum\CommandeStatut::RETOURNEE, \App\Enum\CommandeStatut::A_VERIFIER] as $exclu) {
            $this->assertNotContains($exclu, $retenus, $exclu->value);
        }
    }

    public function testSansVentesLaRubriqueEstVide(): void
    {
        $this->assertSame([], MeilleuresVentes::retenir([], $this->produits(6), 4));
    }

    public function testMoinsDeTroisCookiesVendusLaRubriqueEstMasquee(): void
    {
        $lignes = [['produit_id' => 2, 'vendus' => 9], ['produit_id' => 1, 'vendus' => 4]];

        $this->assertSame([], MeilleuresVentes::retenir($lignes, $this->produits(6), 4));
    }

    public function testLOrdreDeVenteEstRespecteEtBorne(): void
    {
        $lignes = [['produit_id' => 3, 'vendus' => 9], ['produit_id' => 1, 'vendus' => 7], ['produit_id' => 5, 'vendus' => 3], ['produit_id' => 2, 'vendus' => 2], ['produit_id' => 4, 'vendus' => 1]];

        $ids = array_map(static fn (Produit $p): ?int => $p->getId(), MeilleuresVentes::retenir($lignes, $this->produits(6), 4));

        $this->assertSame([3, 1, 5, 2], $ids);
    }

    public function testUnCookieInactifOuInconnuNEstJamaisPropose(): void
    {
        $lignes = [['produit_id' => 99, 'vendus' => 9], ['produit_id' => 1, 'vendus' => 7], ['produit_id' => 2, 'vendus' => 5], ['produit_id' => 3, 'vendus' => 3]];

        $ids = array_map(static fn (Produit $p): ?int => $p->getId(), MeilleuresVentes::retenir($lignes, $this->produits(3), 4));

        $this->assertSame([1, 2, 3], $ids);
    }
}
