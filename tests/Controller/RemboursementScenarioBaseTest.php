<?php

namespace App\Tests\Controller;

use App\Entity\Commande;
use App\Entity\CommandeHistorique;
use App\Entity\Facture;
use App\Entity\Produit;
use App\Enum\CommandeStatut;
use App\Repository\FactureRepository;
use App\Service\PaiementCommandeService;
use App\Service\RemboursementCommandeService;
use App\Service\RestitutionStockService;
use App\Tests\Support\ScenarioStripeBase;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

/**
 * Plan n° 94/138 : remboursement complet, de bout en bout côté serveur, avec la base de test.
 * Paiement confirmé par le webhook (facture, stock retiré), puis remboursement fait dans Stripe et signalé
 * par charge.refunded (partiel puis total, ou total d'un coup) : statut, montant, historique, avoirs, e-mails,
 * cohérence facture/avoirs, rejeu sans effet, et remise en stock décidée par l'administrateur.
 */
class RemboursementScenarioBaseTest extends WebTestCase
{
    use ScenarioStripeBase;

    private const TOTAL_CENTIMES = 1050; // 3 cookies à 3,50 €

    protected function setUp(): void
    {
        $this->demarrerScenario();
    }

    protected function tearDown(): void
    {
        $this->terminerScenario();
        parent::tearDown();
    }

    /** Commande payée par le vrai webhook : [commande, produit]. */
    private function commandePayee(): array
    {
        ['produit' => $produit, 'commande' => $commande] = $this->preparerCommandeEnAttente(stock: 10, quantite: 3);
        [$code, $statut] = $this->evenementStripe('checkout.session.completed', $this->sessionPayee($commande, $this->paiement()));
        $this->assertSame([200, PaiementCommandeService::PAYEE], [$code, $statut]);
        $this->assertSame(7, $this->relire(Produit::class, $produit->getId())->getStock());

        return [$commande->getId(), $produit->getId()];
    }

    private function paiement(): string
    {
        return 'pi_' . $this->marque;
    }

    /** charge.refunded tel que Stripe l'envoie : montant CUMULÉ remboursé sur la charge. */
    private function rembourser(int $cumulCentimes): ?string
    {
        [$code, $statut] = $this->evenementStripe('charge.refunded', [
            'id' => 'ch_' . $this->marque, 'object' => 'charge', 'payment_intent' => $this->paiement(),
            'amount' => self::TOTAL_CENTIMES, 'amount_refunded' => $cumulCentimes, 'refunded' => $cumulCentimes >= self::TOTAL_CENTIMES,
            'currency' => 'eur', 'paid' => true, 'status' => 'succeeded',
        ]);
        $this->assertSame(200, $code);

        return $statut;
    }

    /** @return list<Email> e-mails envoyés au client pendant la dernière requête */
    private function emailsAuClient(string $email): array
    {
        return array_values(array_filter(
            $this->getMailerMessages(),
            static fn ($m): bool => $m instanceof Email && in_array($email, array_map(static fn ($a) => $a->getAddress(), $m->getTo()), true)
        ));
    }

    /** @return array{0: ?Facture, 1: list<Facture>} [facture, avoirs] relus en base */
    private function documents(int $commandeId): array
    {
        $commande = $this->relire(Commande::class, $commandeId);
        $repo = static::getContainer()->get(FactureRepository::class);

        return [$repo->factureDeLaCommande($commande), $repo->avoirsDeLaCommande($commande)];
    }

    public function testRemboursementPartielPuisTotal(): void
    {
        [$commandeId, $produitId] = $this->commandePayee();
        $email = $this->marque . '@exemple.invalid';
        [$facture] = $this->documents($commandeId);
        $this->assertNotNull($facture, 'Facture émise au paiement');
        $this->assertEqualsWithDelta(10.5, $facture->getTotalTtc(), 0.001);

        // 1. Remboursement partiel de 3,50 € (un cookie abîmé)
        $this->assertSame(RemboursementCommandeService::REMBOURSEMENT_PARTIEL, $this->rembourser(350));
        $mails = $this->emailsAuClient($email);
        $commande = $this->relire(Commande::class, $commandeId);
        $this->assertSame(CommandeStatut::PAYEE, $commande->getStatut(), 'Un remboursement partiel ne termine pas la commande');
        $this->assertEqualsWithDelta(3.5, $commande->getMontantRembourse(), 0.001);
        $notes = array_map(static fn (CommandeHistorique $h): string => (string) $h->getNote(), $commande->getHistorique()->toArray());
        $this->assertNotEmpty(array_filter($notes, static fn (string $n): bool => str_contains($n, 'Remboursement partiel') && str_contains($n, '3,50 €')));
        [, $avoirs] = $this->documents($commandeId);
        $this->assertCount(1, $avoirs);
        $this->assertEqualsWithDelta(-3.5, $avoirs[0]->getTotalTtc(), 0.001);
        $this->assertSame($facture->getId(), $avoirs[0]->getFactureOrigine()?->getId(), 'L\'avoir référence la facture');
        $this->assertCount(1, $mails, 'Un e-mail avec l\'avoir');
        $this->assertStringContainsString($avoirs[0]->getNumero(), (string) $mails[0]->getSubject());
        $this->assertCount(1, $mails[0]->getAttachments(), 'Avoir PDF joint');

        // Rejeu du même événement : rien ne change, pas de second avoir ni d'e-mail
        $this->assertSame(RemboursementCommandeService::DEJA_TRAITEE, $this->rembourser(350));
        $this->assertCount(0, $this->emailsAuClient($email));
        $this->assertCount(1, $this->documents($commandeId)[1]);

        // 2. Le reste : remboursement cumulé = total -> « Remboursée »
        $this->assertSame(RemboursementCommandeService::REMBOURSEE, $this->rembourser(self::TOTAL_CENTIMES));
        $this->assertCount(1, $this->emailsAuClient($email));
        $commande = $this->relire(Commande::class, $commandeId);
        $this->assertSame(CommandeStatut::REMBOURSEE, $commande->getStatut());
        $this->assertEqualsWithDelta(10.5, $commande->getMontantRembourse(), 0.001);
        [$facture, $avoirs] = $this->documents($commandeId);
        $this->assertCount(2, $avoirs);
        $this->assertEqualsWithDelta(-$facture->getTotalTtc(), array_sum(array_map(static fn (Facture $a): float => $a->getTotalTtc(), $avoirs)), 0.001, 'Avoirs = facture : solde nul');
        $this->assertEqualsWithDelta(-$facture->getTotalHt(), array_sum(array_map(static fn (Facture $a): float => $a->getTotalHt(), $avoirs)), 0.02);

        // Stock : jamais remis automatiquement (produits alimentaires)
        $this->assertSame(7, $this->relire(Produit::class, $produitId)->getStock());
        $this->assertTrue($commande->isStockRetire());
        $this->assertFalse($commande->isStockRestitue());
    }

    public function testRemboursementTotalPuisRemiseEnStockParLAdministrateur(): void
    {
        [$commandeId, $produitId] = $this->commandePayee();

        $this->assertSame(RemboursementCommandeService::REMBOURSEE, $this->rembourser(self::TOTAL_CENTIMES));
        $this->assertCount(1, $this->emailsAuClient($this->marque . '@exemple.invalid'));
        $this->assertSame(RemboursementCommandeService::DEJA_TRAITEE, $this->rembourser(self::TOTAL_CENTIMES), 'Rejeu sans effet');
        [$facture, $avoirs] = $this->documents($commandeId);
        $this->assertCount(1, $avoirs);
        $this->assertEqualsWithDelta(-$facture->getTotalTtc(), $avoirs[0]->getTotalTtc(), 0.001);
        $this->assertSame(CommandeStatut::REMBOURSEE, $this->relire(Commande::class, $commandeId)->getStatut());
        $this->assertSame(7, $this->relire(Produit::class, $produitId)->getStock());

        // L'administrateur coche « Stock remis en vente » : stock restitué une seule fois, tracé
        $restitution = static::getContainer()->get(RestitutionStockService::class);
        $commande = $this->relire(Commande::class, $commandeId);
        $restitution->restituer($commande, 'admin@exemple.invalid');
        $this->em()->flush();
        $this->assertSame(10, $this->relire(Produit::class, $produitId)->getStock());
        $commande = $this->relire(Commande::class, $commandeId);
        $this->assertTrue($commande->isStockRestitue());

        $this->expectException(\DomainException::class);
        $restitution->restituer($commande);
    }
}
