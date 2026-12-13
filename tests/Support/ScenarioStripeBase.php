<?php

namespace App\Tests\Support;

use App\Entity\Commande;
use App\Entity\CommandeHistorique;
use App\Entity\CompositionBoxPersonnalisable;
use App\Entity\Facture;
use App\Entity\LigneCommande;
use App\Entity\LignePanier;
use App\Entity\Panier;
use App\Entity\Produit;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Scénarios de paiement de bout en bout côté serveur, avec la base de test : un client, un cookie, un panier,
 * une commande « En attente » comme celle que crée create-checkout-session, puis des événements Stripe SIGNÉS
 * envoyés au vrai webhook (/webhook/stripe). Rien ne part chez Stripe.
 *
 * À utiliser dans un WebTestCase : appeler demarrerScenario() dans setUp() et terminerScenario() dans tearDown().
 */
trait ScenarioStripeBase
{
    private const SECRET_WEBHOOK_ESSAI = 'whsec_scenario_essai';

    private KernelBrowser $navigateur;
    private string $marque;
    private ?string $secretAvant = null;
    private ?string $facturesAvant = null;
    private string $dossierFactures;

    private function demarrerScenario(): void
    {
        // PDF des factures dans un dossier jetable : jamais mêlés à ceux du développement (var/factures)
        $this->facturesAvant = $_SERVER['FACTURES_DIR'] ?? null;
        $this->dossierFactures = sys_get_temp_dir() . '/perline-factures-' . bin2hex(random_bytes(4));
        $_SERVER['FACTURES_DIR'] = $_ENV['FACTURES_DIR'] = $this->dossierFactures;
        $this->navigateur = static::createClient();
        $this->navigateur->disableReboot();
        $this->marque = 'scn' . bin2hex(random_bytes(4));
        $this->secretAvant = $_ENV['STRIPE_WEBHOOK_SECRET'] ?? null;
        $_ENV['STRIPE_WEBHOOK_SECRET'] = self::SECRET_WEBHOOK_ESSAI;
    }

    private function terminerScenario(): void
    {
        if ($this->secretAvant === null) {
            unset($_ENV['STRIPE_WEBHOOK_SECRET']);
        } else {
            $_ENV['STRIPE_WEBHOOK_SECRET'] = $this->secretAvant;
        }
        if ($this->facturesAvant === null) {
            unset($_SERVER['FACTURES_DIR'], $_ENV['FACTURES_DIR']);
        } else {
            $_SERVER['FACTURES_DIR'] = $_ENV['FACTURES_DIR'] = $this->facturesAvant;
        }
        (new \Symfony\Component\Filesystem\Filesystem())->remove($this->dossierFactures);

        $em = $this->em();
        $em->clear();
        $commandes = $em->createQuery('SELECT c.id FROM ' . Commande::class . ' c WHERE c.numeroCommande LIKE :m OR c.emailInvite LIKE :m')->setParameter('m', $this->marque . '%')->getSingleColumnResult();
        if ($commandes !== []) {
            // DQL : contourne volontairement les gardes d'immuabilité (factures, historique), réservées à l'application
            $em->createQuery('DELETE FROM ' . CommandeHistorique::class . ' h WHERE h.commande IN (:c)')->setParameter('c', $commandes)->execute();
            $em->createQuery('UPDATE ' . Facture::class . ' f SET f.factureOrigine = NULL WHERE f.commande IN (:c)')->setParameter('c', $commandes)->execute();
            $em->createQuery('DELETE FROM ' . Facture::class . ' f WHERE f.commande IN (:c)')->setParameter('c', $commandes)->execute();
            $lignes = $em->createQuery('SELECT l.id FROM ' . LigneCommande::class . ' l WHERE l.commande IN (:c)')->setParameter('c', $commandes)->getSingleColumnResult();
            if ($lignes !== []) {
                $em->createQuery('DELETE FROM ' . CompositionBoxPersonnalisable::class . ' x WHERE x.ligneCommande IN (:l)')->setParameter('l', $lignes)->execute();
            }
            $em->createQuery('DELETE FROM ' . LigneCommande::class . ' l WHERE l.commande IN (:c)')->setParameter('c', $commandes)->execute();
            $em->createQuery('DELETE FROM ' . Commande::class . ' c WHERE c.id IN (:c)')->setParameter('c', $commandes)->execute();
        }
        $users = $em->createQuery('SELECT u.id FROM ' . User::class . ' u WHERE u.email LIKE :m')->setParameter('m', $this->marque . '%')->getSingleColumnResult();
        if ($users !== []) {
            $paniers = $em->createQuery('SELECT p.id FROM ' . Panier::class . ' p WHERE p.user IN (:u)')->setParameter('u', $users)->getSingleColumnResult();
            if ($paniers !== []) {
                $em->createQuery('DELETE FROM ' . LignePanier::class . ' l WHERE l.panier IN (:p)')->setParameter('p', $paniers)->execute();
                $em->createQuery('DELETE FROM ' . Panier::class . ' p WHERE p.id IN (:p)')->setParameter('p', $paniers)->execute();
            }
            $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.id IN (:u)')->setParameter('u', $users)->execute();
        }
        $em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name LIKE :m')->setParameter('m', $this->marque . '%')->execute();
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Client + cookie (stock donné) + panier contenant $quantite cookies + commande « En attente » figée
     * (même contenu, total = quantité × 3,50 €, livraison offerte), rattachée à la session Stripe $session.
     *
     * @return array{user: User, produit: Produit, commande: Commande}
     */
    private function preparerCommandeEnAttente(int $stock = 10, int $quantite = 2, ?string $session = null, string $suffixe = ''): array
    {
        $em = $this->em();
        $user = (new User())->setEmail($this->marque . $suffixe . '@exemple.invalid')->setNom('Essai')->setPrenom('Camille')->setRoles(['ROLE_USER'])->setPassword('!');
        $produit = (new Produit())->setName($this->marque . $suffixe . ' Cookie')->setPrix(3.5)->setDescription('Essai')->setStock($stock)->setImage('essai.png')->setIsActive(true);
        $panier = (new Panier())->setUser($user);
        $ligne = (new LignePanier())->setProduit($produit)->setQuantite($quantite);
        $panier->addLignePanier($ligne);

        $commande = (new Commande())
            ->setNumeroCommande($this->marque . '-1' . $suffixe)
            ->setUser($user)
            ->setTotalTTC(3.5 * $quantite)
            ->setFraisLivraison(0.0)
            ->setStripeSessionId($session ?? 'cs_test_' . $this->marque . $suffixe);
        $commande->addLigneCommande((new LigneCommande())->setProduit($produit)->setQuantite($quantite)->setPrixUnitaire(3.5)->setTauxTva(5.5));
        $ht = round(3.5 * $quantite / 1.055, 2);
        $commande->figerTva($ht, round(3.5 * $quantite - $ht, 2), [['taux' => 5.5, 'ht' => $ht, 'tva' => round(3.5 * $quantite - $ht, 2), 'ttc' => 3.5 * $quantite]]);

        foreach ([$user, $produit, $panier, $ligne, $commande] as $entite) {
            $em->persist($entite);
        }
        $em->flush();

        return ['user' => $user, 'produit' => $produit, 'commande' => $commande];
    }

    /**
     * Envoie un événement Stripe signé au webhook ; renvoie [code HTTP, statut renvoyé par le webhook].
     *
     * @param array<string, mixed> $objet
     *
     * @return array{0: int, 1: ?string}
     */
    private function evenementStripe(string $type, array $objet): array
    {
        $payload = (string) json_encode([
            'id' => 'evt_' . $this->marque . bin2hex(random_bytes(3)),
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $objet],
        ], JSON_THROW_ON_ERROR);
        $t = time();
        $signature = sprintf('t=%d,v1=%s', $t, hash_hmac('sha256', $t . '.' . $payload, self::SECRET_WEBHOOK_ESSAI));

        $this->navigateur->request('POST', '/webhook/stripe', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature], $payload);
        $reponse = $this->navigateur->getResponse();

        return [$reponse->getStatusCode(), json_decode((string) $reponse->getContent(), true)['status'] ?? null];
    }

    /** Session Checkout telle que Stripe l'envoie (complétée, payée, montant de la commande). */
    private function sessionPayee(Commande $commande, string $paymentIntent): array
    {
        return [
            'id' => $commande->getStripeSessionId(),
            'object' => 'checkout.session',
            'client_reference_id' => (string) $commande->getId(),
            'payment_status' => 'paid',
            'currency' => 'eur',
            'amount_total' => (int) round($commande->getTotalTTC() * 100),
            'payment_intent' => $paymentIntent,
        ];
    }

    /** Relit une entité depuis la base (et non depuis la mémoire). */
    private function relire(string $classe, int $id): object
    {
        $this->em()->clear();

        return $this->em()->find($classe, $id);
    }
}
