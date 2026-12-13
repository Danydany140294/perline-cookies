<?php

namespace App\Service;

use App\Entity\Adresse;
use App\Entity\Commande;
use App\Entity\CompositionBoxPersonnalisable;
use App\Entity\LigneCommande;
use App\Entity\LignePanier;
use App\Enum\ModeLivraison;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Lance le paiement : fige la commande « En attente » (lignes, composition des box, adresse, frais, TVA) puis crée la
 * session Stripe Checkout. Commun au client connecté (create-checkout-session) et à la commande sans compte.
 *
 * Le montant envoyé à Stripe est calculé ICI, côté serveur (prix relus sur les produits et les box, frais par
 * FraisLivraisonService) ; le webhook comparera le montant payé à CETTE commande, jamais au panier du moment.
 * Les contrôles (mode proposé, zone, stock, prix) sont faits AVANT, par l'appelant.
 */
class LancementPaiement
{
    public function __construct(
        private FraisLivraisonService $fraisLivraisonService,
        private DelaisLivraison $delaisLivraison,
        private CalculTva $calculTva,
        private EntityManagerInterface $em,
        private StripeCheckout $stripe,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param list<LignePanier> $lignes lignes du panier (en base pour un compte, reconstituées de la session pour un invité)
     *
     * @return object session Stripe (id, url)
     *
     * @throws \Throwable échec Stripe : la commande « En attente » est alors supprimée
     */
    public function lancer(
        Commande $commande,
        array $lignes,
        ModeLivraison $mode,
        ?Adresse $adresse,
        ?string $destinataire,
        ?string $telephone,
        string $email,
        ?string $retourAnnulation = null,
    ): object {
        $lineItems = [];
        $commande->setModeLivraison($mode);
        if ($adresse !== null) {
            // Adresse COPIÉE dans la commande : la modifier ou la supprimer plus tard ne l'affecte jamais
            $commande->figerAdresse($adresse, $destinataire, $telephone);
            if ($adresse->getId() === null) {
                $commande->setAdresseLivraison(null); // commande sans compte : seule la copie existe, aucune adresse enregistrée
            }

            // Période de livraison annoncée au client : mémorisée, pour l'e-mail et le compte (elle ne bouge plus ensuite)
            $estimation = $this->delaisLivraison->estimer(new \DateTimeImmutable());
            $commande->setLivraisonEstimee($estimation['debut'], $estimation['fin']);
        }

        foreach ($lignes as $ligne) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => ['name' => $ligne->getNomArticle()],
                    'unit_amount' => self::enCentimes($ligne->getPrixUnitaire()),
                ],
                'quantity' => $ligne->getQuantite(),
            ];

            $ligneCommande = new LigneCommande();
            $ligneCommande->setProduit($ligne->getProduit());
            $ligneCommande->setBox($ligne->getBox());
            $ligneCommande->setQuantite($ligne->getQuantite());
            $ligneCommande->setPrixUnitaire($ligne->getPrixUnitaire());
            // Taux de TVA figé sur la ligne (celui du produit ou de la box à cet instant)
            $ligneCommande->setTauxTva($ligne->getProduit()?->getTauxTva() ?? $ligne->getBox()?->getTauxTva() ?? 5.5);

            // Composition FIGÉE sur la ligne (cookies et quantités PAR BOX) : box perso = choix du
            // client, box classique = recette au moment de la commande. Modifier la recette plus tard
            // ne change jamais cette commande, et le stock sera retiré d'après ces lignes.
            if ($ligne->isBoxPersonnalisable()) {
                foreach ($ligne->getCompositionsPanier() as $compo) {
                    $compoBox = new CompositionBoxPersonnalisable();
                    $compoBox->setProduit($compo->getProduit());
                    $compoBox->setQuantite($compo->getQuantite());
                    $ligneCommande->addCompositionBox($compoBox);
                }
            } elseif ($ligne->getBox() !== null) {
                foreach ($ligne->getBox()->getCompositions() as $composition) {
                    $compoBox = new CompositionBoxPersonnalisable();
                    $compoBox->setProduit($composition->getProduit());
                    $compoBox->setQuantite($composition->getQuantite());
                    $ligneCommande->addCompositionBox($compoBox);
                }
            }

            $commande->addLigneCommande($ligneCommande);
        }

        // Frais de livraison : même service que l'affichage, ajoutés au montant Stripe
        $sousTotalCentimes = 0;
        foreach ($lineItems as $lineItem) {
            $sousTotalCentimes += $lineItem['price_data']['unit_amount'] * $lineItem['quantity'];
        }

        $fraisCentimes = $this->fraisLivraisonService->calculer(
            $sousTotalCentimes,
            $mode === ModeLivraison::RETRAIT ? FraisLivraisonService::MODE_RETRAIT : FraisLivraisonService::MODE_LIVRAISON
        );

        if ($fraisCentimes > 0) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => ['name' => 'Livraison'],
                    'unit_amount' => $fraisCentimes,
                ],
                'quantity' => 1,
            ];
        }

        // Commande « En attente » enregistrée (total = articles + livraison, en euros) pour obtenir son id,
        // transmis à Stripe via client_reference_id.
        $commande->setTotalTTC(($sousTotalCentimes + $fraisCentimes) / 100);
        $commande->setFraisLivraison($fraisCentimes / 100);

        // Ventilation HT / TVA par taux, FIGÉE sur la commande (les prix affichés sont TTC et ne changent pas)
        $tva = $this->calculTva->calculer(array_map(
            static fn (LigneCommande $l): array => ['ttc' => (int) round($l->getPrixUnitaire() * 100) * $l->getQuantite(), 'taux' => $l->getTauxTva() ?? 5.5],
            $commande->getLignesCommande()->toArray()
        ), $fraisCentimes);
        $commande->figerTva(
            $tva['ht'] / 100,
            $tva['tva'] / 100,
            array_map(static fn (array $d): array => ['taux' => $d['taux'], 'ht' => $d['ht'] / 100, 'tva' => $d['tva'] / 100, 'ttc' => $d['ttc'] / 100], $tva['detail'])
        );
        $this->em->persist($commande);
        $this->em->flush();

        $parametresStripe = [
            'payment_method_types' => ['card'],
            'line_items' => $lineItems,
            'mode' => 'payment',
            'success_url' => $this->urls->generate('app_paiement_success_stripe', [], UrlGeneratorInterface::ABSOLUTE_URL) . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $retourAnnulation ?? $this->urls->generate('app_panier_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'customer_email' => $email,
            'client_reference_id' => (string) $commande->getId(),
        ];

        try {
            $session = $this->stripe->creer($parametresStripe);
        } catch (\Throwable $e) {
            // Stripe a refusé : la commande « En attente » ne servirait à rien.
            $this->em->remove($commande);
            $this->em->flush();
            throw $e;
        }

        $commande->setStripeSessionId((string) $session->id);
        $this->em->flush();

        return $session;
    }

    /** Convertit un prix en euros (float) en centimes (int), arrondi correctement. */
    public static function enCentimes(float $euros): int
    {
        return (int) round($euros * 100);
    }
}
