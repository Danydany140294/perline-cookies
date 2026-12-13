<?php

namespace App\Tests\Controller;

use App\Entity\Commande;
use App\Entity\User;
use App\Service\PaiementCommandeService;
use App\Service\StatistiquesPeriode;
use App\Tests\Support\ScenarioStripeBase;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Plan n° 76 : statistiques sur une période, avec la base de test. Deux commandes payées par le vrai webhook (factures
 * émises), une remboursée en partie, une restée en attente, une payée hors période : seules les bonnes sont comptées,
 * et le tableau de bord les affiche.
 */
class StatistiquesPeriodeBaseTest extends WebTestCase
{
    use ScenarioStripeBase;

    protected function setUp(): void
    {
        $this->demarrerScenario();
    }

    protected function tearDown(): void
    {
        $this->terminerScenario();
        parent::tearDown();
    }

    private function payer(string $suffixe, int $quantite): Commande
    {
        ['commande' => $commande] = $this->preparerCommandeEnAttente(stock: 50, quantite: $quantite, suffixe: $suffixe);
        [, $statut] = $this->evenementStripe('checkout.session.completed', $this->sessionPayee($commande, 'pi_' . $this->marque . $suffixe));
        $this->assertSame(PaiementCommandeService::PAYEE, $statut);

        return $commande;
    }

    /** @return array<string, mixed> statistiques d'aujourd'hui, limitées aux articles de ce test */
    private function aujourdhui(): array
    {
        $r = static::getContainer()->get(StatistiquesPeriode::class)->calculer(new \DateTimeImmutable('today'), new \DateTimeImmutable('today'), 1000);
        $r['articles'] = array_values(array_filter($r['articles'], fn (array $a): bool => str_starts_with($a['nom'], $this->marque)));

        return $r;
    }

    public function testSeulesLesCommandesPayeesDeLaPeriodeComptent(): void
    {
        $avant = $this->aujourdhui(); // la base de test peut déjà contenir des ventes du jour : on mesure l'écart
        $this->payer('a', 2);                                   // 7,00 €
        $this->payer('b', 4);                                   // 14,00 €, dont 3,50 € remboursés
        $this->evenementStripe('charge.refunded', ['id' => 'ch_' . $this->marque, 'object' => 'charge', 'payment_intent' => 'pi_' . $this->marque . 'b', 'amount' => 1400, 'amount_refunded' => 350, 'refunded' => false]);
        $this->preparerCommandeEnAttente(quantite: 3, suffixe: 'c');  // jamais payée
        $horsPeriode = $this->payer('d', 1);                    // payée « il y a 40 jours »
        $this->em()->getConnection()->executeStatement('UPDATE facture SET date_emission = DATE_SUB(NOW(), INTERVAL 40 DAY) WHERE commande_id = ?', [$horsPeriode->getId()]);

        $apres = $this->aujourdhui();

        $this->assertSame(2, $apres['commandes'] - $avant['commandes']);
        $this->assertEqualsWithDelta(7.0 + 14.0 - 3.5, $apres['ca_ttc'] - $avant['ca_ttc'], 0.001);
        $this->assertSame([[$this->marque . 'b Cookie', 4, 14.0], [$this->marque . 'a Cookie', 2, 7.0]], array_map(static fn (array $a): array => [$a['nom'], $a['quantite'], $a['ca_ttc']], $apres['articles']));
        if ($avant['commandes'] === 0) {
            $this->assertSame(8.75, $apres['panier_moyen']); // 17,50 / 2
        }

        // Période passée : la commande payée il y a 40 jours y est, les autres non
        $passe = static::getContainer()->get(StatistiquesPeriode::class)->calculer(new \DateTimeImmutable('-41 days'), new \DateTimeImmutable('-39 days'), 1000);
        $this->assertContains($this->marque . 'd Cookie', array_column($passe['articles'], 'nom'));
        $this->assertNotContains($this->marque . 'a Cookie', array_column($passe['articles'], 'nom'));
    }

    public function testLeTableauDeBordAfficheLaPeriodeChoisie(): void
    {
        $this->payer('a', 2);
        $admin = (new User())->setEmail($this->marque . 'admin@exemple.invalid')->setNom('Admin')->setPrenom('Essai')->setRoles(['ROLE_ADMIN'])->setPassword('!');
        $this->em()->persist($admin);
        $this->em()->flush();
        $this->navigateur->loginUser($admin);
        $jour = (new \DateTimeImmutable('today'))->format('Y-m-d');

        $crawler = $this->navigateur->request('GET', '/admin', ['du' => $jour, 'au' => $jour]);

        $this->assertResponseIsSuccessful();
        $this->assertSame($jour, $crawler->filter('#periode-du')->attr('value'));
        $this->assertGreaterThanOrEqual(1, (int) $crawler->filter('#periode-commandes')->text());
        $this->assertStringContainsString($this->marque . 'a Cookie', $crawler->filter('#periode-articles')->text());

        // Saisie invalide : période par défaut (30 derniers jours), pas d'erreur
        $crawler = $this->navigateur->request('GET', '/admin', ['du' => 'pas-une-date', 'au' => '2026-13-45']);
        $this->assertResponseIsSuccessful();
        $this->assertSame((new \DateTimeImmutable('today -29 days'))->format('Y-m-d'), $crawler->filter('#periode-du')->attr('value'));
    }
}
