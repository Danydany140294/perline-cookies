<?php

namespace App\Tests\Service;

use App\Service\StatistiquesPeriode;
use PHPUnit\Framework\TestCase;

/** Plan n° 76 : calculs des statistiques sur une période (sans base). */
class StatistiquesPeriodeTest extends TestCase
{
    private static function commande(float $ttc, ?float $ht, float $rembourse = 0.0): array
    {
        return ['id' => 1, 'total_ttc' => $ttc, 'total_ht' => $ht, 'montant_rembourse' => $rembourse];
    }

    public function testSansCommandeToutEstAZeroEtLePanierMoyenNeDiviseParZero(): void
    {
        $r = StatistiquesPeriode::agreger([], []);

        $this->assertSame(0, $r['commandes']);
        $this->assertSame(0.0, (float) $r['ca_ttc']);
        $this->assertSame(0.0, $r['panier_moyen']);
        $this->assertSame([], $r['articles']);
    }

    public function testChiffreDAffairesEtPanierMoyen(): void
    {
        // 10,50 + 20,00 + 4,50 = 35,00 € pour 3 commandes -> panier moyen 11,67 €
        $r = StatistiquesPeriode::agreger([self::commande(10.5, 9.95), self::commande(20.0, 18.96), self::commande(4.5, 4.27)], []);

        $this->assertSame(3, $r['commandes']);
        $this->assertEqualsWithDelta(35.0, $r['ca_ttc'], 0.001);
        $this->assertEqualsWithDelta(33.18, $r['ca_ht'], 0.001);
        $this->assertSame(11.67, $r['panier_moyen']);
    }

    public function testRemboursementPartielDeduitEtHtAuProrata(): void
    {
        // 20 € dont 5 € remboursés : 15 € TTC, HT 18 × 15/20 = 13,50 € ; la commande compte toujours
        $r = StatistiquesPeriode::agreger([self::commande(20.0, 18.0, 5.0)], []);

        $this->assertSame(1, $r['commandes']);
        $this->assertEqualsWithDelta(15.0, $r['ca_ttc'], 0.001);
        $this->assertEqualsWithDelta(13.5, $r['ca_ht'], 0.001);
        $this->assertSame(15.0, $r['panier_moyen']);
    }

    public function testCommandeSansHtFigeeComptee(): void
    {
        $r = StatistiquesPeriode::agreger([self::commande(10.0, null), self::commande(10.0, 9.48)], []);

        $this->assertSame(1, $r['sans_ht']);
        $this->assertEqualsWithDelta(20.0, $r['ca_ttc'], 0.001);
        $this->assertEqualsWithDelta(9.48, $r['ca_ht'], 0.001);
    }

    public function testArticlesTriesParQuantiteDecroissantePuisVentesPuisNomEtLimites(): void
    {
        $lignes = [
            ['produit_id' => 1, 'box_id' => null, 'nom' => 'Cookie B', 'quantite' => '4', 'ca_ttc' => '14.00'],
            ['produit_id' => 2, 'box_id' => null, 'nom' => 'Cookie A', 'quantite' => '4', 'ca_ttc' => '14.00'],
            ['produit_id' => null, 'box_id' => 7, 'nom' => 'Box Découverte', 'quantite' => '4', 'ca_ttc' => '96.00'],
            ['produit_id' => 3, 'box_id' => null, 'nom' => 'Cookie C', 'quantite' => '9', 'ca_ttc' => '31.50'],
            ['produit_id' => 4, 'box_id' => null, 'nom' => 'Cookie D', 'quantite' => '1', 'ca_ttc' => '3.50'],
        ];

        $r = StatistiquesPeriode::agreger([], $lignes, 4);

        $this->assertSame(['Cookie C', 'Box Découverte', 'Cookie A', 'Cookie B'], array_column($r['articles'], 'nom'));
        $this->assertSame([9, 4, 4, 4], array_column($r['articles'], 'quantite'));
        $this->assertSame(96.0, $r['articles'][1]['ca_ttc']);
    }

    public function testBornesRemisesAMinuitDansLOrdreEtLimiteesADeuxAns(): void
    {
        [$du, $au] = StatistiquesPeriode::bornes(new \DateTimeImmutable('2026-12-13 15:30'), new \DateTimeImmutable('2026-12-01 08:00'));
        $this->assertSame(['2026-12-01 00:00', '2026-12-13 00:00'], [$du->format('Y-m-d H:i'), $au->format('Y-m-d H:i')]);

        [$du, $au] = StatistiquesPeriode::bornes(new \DateTimeImmutable('2000-01-01'), new \DateTimeImmutable('2026-12-13'));
        $this->assertSame('2026-12-13', $au->format('Y-m-d'));
        $this->assertSame(StatistiquesPeriode::DUREE_MAX_JOURS - 1, (int) $du->diff($au)->days);
    }
}
