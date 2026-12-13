<?php

namespace App\Tests\Controller;

use App\Entity\Commande;
use App\Entity\LignePanier;
use App\Entity\Panier;
use App\Entity\Produit;
use App\Enum\CommandeStatut;
use App\Service\PaiementCommandeService;
use App\Service\TraitementEvenementStripe;
use App\Tests\Support\ScenarioStripeBase;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Plan n° 12/123 : carte refusée (par exemple 4000 0000 0000 0002) sur la page Stripe Checkout.
 *
 * Ce que Stripe fait vraiment : il affiche « Votre carte a été refusée » sur SA page, le client peut réessayer ;
 * la session reste ouverte, et seuls des événements d'échec (payment_intent.payment_failed, charge.failed)
 * partent, jamais checkout.session.completed. Si le client abandonne, la session expire
 * (checkout.session.expired). À aucun moment la commande ne doit être payée, le stock retiré ou le panier vidé.
 */
class PaiementCarteRefuseeBaseTest extends WebTestCase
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

    /** Événements d'échec envoyés par Stripe pour une carte refusée (code card_declined). */
    private function envoyerRefusDeCarte(Commande $commande): void
    {
        $erreur = ['code' => 'card_declined', 'decline_code' => 'generic_decline', 'message' => 'Your card was declined.', 'type' => 'card_error'];

        [$code, $statut] = $this->evenementStripe('payment_intent.payment_failed', [
            'id' => 'pi_' . $this->marque, 'object' => 'payment_intent', 'status' => 'requires_payment_method',
            'amount' => (int) round($commande->getTotalTTC() * 100), 'currency' => 'eur', 'last_payment_error' => $erreur,
        ]);
        $this->assertSame([200, TraitementEvenementStripe::IGNORE], [$code, $statut], 'Le refus est reçu (200) et ignoré');

        [$code, $statut] = $this->evenementStripe('charge.failed', [
            'id' => 'ch_' . $this->marque, 'object' => 'charge', 'status' => 'failed', 'paid' => false,
            'payment_intent' => 'pi_' . $this->marque, 'amount' => (int) round($commande->getTotalTTC() * 100),
            'amount_refunded' => 0, 'refunded' => false, 'failure_code' => 'card_declined', 'failure_message' => 'Your card was declined.',
        ]);
        $this->assertSame([200, TraitementEvenementStripe::IGNORE], [$code, $statut]);
    }

    private function quantiteAuPanier(int $userId): int
    {
        $this->em()->clear();
        $panier = $this->em()->getRepository(Panier::class)->findOneBy(['user' => $userId]);

        return $panier === null ? 0 : array_sum(array_map(static fn (LignePanier $l): int => (int) $l->getQuantite(), $panier->getLignesPanier()->toArray()));
    }

    public function testCarteRefuseeNePaieRienNeRetireRienEtGardeLePanier(): void
    {
        ['user' => $user, 'produit' => $produit, 'commande' => $commande] = $this->preparerCommandeEnAttente(stock: 10, quantite: 2);

        $this->envoyerRefusDeCarte($commande);

        $commande = $this->relire(Commande::class, $commande->getId());
        $this->assertSame(CommandeStatut::EN_ATTENTE, $commande->getStatut(), 'Aucune commande payée');
        $this->assertNull($commande->getStripePaymentIntentId());
        $this->assertFalse($commande->isStockRetire());
        $this->assertCount(0, $commande->getFactures(), 'Aucune facture');
        $this->assertSame(10, $this->relire(Produit::class, $produit->getId())->getStock(), 'Aucun décrément de stock');
        $this->assertSame(2, $this->quantiteAuPanier($user->getId()), 'Panier conservé');
        $this->assertEmailCount(0);

        // Le client réessaie avec une autre carte : la même session aboutit, le paiement passe normalement
        [$code, $statut] = $this->evenementStripe('checkout.session.completed', $this->sessionPayee($commande, 'pi_' . $this->marque));
        $this->assertSame([200, PaiementCommandeService::PAYEE], [$code, $statut]);
        $this->assertSame(8, $this->relire(Produit::class, $produit->getId())->getStock());
    }

    public function testCarteRefuseePuisAbandonAnnuleLaCommandeAvecUnMessageClairEtGardeLePanier(): void
    {
        ['user' => $user, 'produit' => $produit, 'commande' => $commande] = $this->preparerCommandeEnAttente(stock: 10, quantite: 2);
        $this->envoyerRefusDeCarte($commande);

        // Retour sur le site par le bouton « retour » de Stripe (cancel_url = panier) : le panier est intact
        $this->navigateur->loginUser($user);
        $this->navigateur->request('GET', '/panier');
        $this->assertResponseIsSuccessful();
        $this->assertSame(2, $this->quantiteAuPanier($user->getId()));

        // Abandon : Stripe fait expirer la session
        [$code, $statut] = $this->evenementStripe('checkout.session.expired', [
            'id' => $commande->getStripeSessionId(), 'object' => 'checkout.session', 'client_reference_id' => (string) $commande->getId(),
            'payment_status' => 'unpaid', 'status' => 'expired', 'currency' => 'eur', 'amount_total' => (int) round($commande->getTotalTTC() * 100),
        ]);
        $this->assertSame([200, PaiementCommandeService::ANNULEE], [$code, $statut]);

        $commande = $this->relire(Commande::class, $commande->getId());
        $this->assertSame(CommandeStatut::ANNULEE, $commande->getStatut());
        $this->assertFalse($commande->isStockRetire());
        $this->assertCount(0, $commande->getFactures());
        $this->assertSame(10, $this->relire(Produit::class, $produit->getId())->getStock());
        $this->assertSame(2, $this->quantiteAuPanier($user->getId()), 'Le panier reste disponible pour repasser commande');

        // Message clair : e-mail « paiement non abouti » (aucun montant débité) ...
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertEmailAddressContains($email, 'To', $user->getEmail());
        $this->assertEmailHeaderSame($email, 'Subject', 'Votre paiement n\'a pas abouti (commande ' . $commande->getNumeroCommande() . ')');
        $this->assertEmailHtmlBodyContains($email, 'aucun montant n\'a été débité');

        // ... et la page de confirmation affiche « Le paiement n'a pas abouti »
        $this->navigateur->request('GET', '/paiement/etat', ['session_id' => $commande->getStripeSessionId()]);
        $this->assertSame(['etat' => 'echec'], json_decode((string) $this->navigateur->getResponse()->getContent(), true));
    }
}
