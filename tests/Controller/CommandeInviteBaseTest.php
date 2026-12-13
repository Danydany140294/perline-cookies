<?php

namespace App\Tests\Controller;

use App\Entity\Commande;
use App\Entity\Produit;
use App\Entity\User;
use App\Enum\CommandeStatut;
use App\Service\PaiementCommandeService;
use App\Service\TraitementEvenementStripe;
use App\Tests\Support\FauxStripeCheckout;
use App\Tests\Support\ScenarioStripeBase;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

/**
 * Plan n° 43/44 : commande sans compte (achat invité). Parcours complet (panier, formulaire, session Stripe simulée,
 * webhook payé, e-mail avec lien de suivi), puis page de suivi en lecture seule : lien valide accepté, lien
 * inconnu, expiré ou d'une commande avec compte refusé (404), aucune donnée d'une autre commande visible.
 */
class CommandeInviteBaseTest extends WebTestCase
{
    use ScenarioStripeBase;

    private const XHR = ['HTTP_X-Requested-With' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json'];

    private ?string $fonctionAvant = null;
    private bool $demarre = false;

    protected function tearDown(): void
    {
        if ($this->demarre) {
            $this->terminerScenario();
        }
        if ($this->fonctionAvant === null) {
            unset($_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'], $_ENV['BOUTIQUE_FONCTION_ACHAT_INVITE']);
        } else {
            $_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $_ENV['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $this->fonctionAvant;
        }
        FauxStripeCheckout::$sessions = [];
        parent::tearDown();
    }

    /** La fonction est lue au démarrage du noyau : à fixer AVANT de créer le navigateur. */
    private function demarrer(bool $achatInvite): void
    {
        $this->fonctionAvant = $_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'] ?? null;
        $_SERVER['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $_ENV['BOUTIQUE_FONCTION_ACHAT_INVITE'] = $achatInvite ? '1' : '0';
        $this->demarrerScenario();
        $this->demarre = true;
    }

    private function cookie(int $stock = 10): Produit
    {
        $p = (new Produit())->setName($this->marque . ' Cookie')->setPrix(3.5)->setDescription('Essai')->setImage('essai.png')->setStock($stock)->setIsActive(true);
        $this->em()->persist($p);
        $this->em()->flush();

        return $p;
    }

    private function ajouterAuPanier(Produit $p, int $quantite): void
    {
        $this->navigateur->request('GET', '/panier/jeton');
        $jeton = (string) json_decode((string) $this->navigateur->getResponse()->getContent(), true)['token'];
        $this->navigateur->request('POST', '/panier/ajouter-produit/' . $p->getId(), ['quantite' => $quantite], [], self::XHR + ['HTTP_X-CSRF-TOKEN' => $jeton]);
        $this->assertResponseIsSuccessful();
    }

    /** Commande sans compte payée, enregistrée directement, avec un lien de suivi créé à la date donnée. */
    private function commandeInvite(string $suffixe, \DateTimeImmutable $creeLe, int $jours = 60): array
    {
        $commande = (new Commande())
            ->setNumeroCommande($this->marque . '-' . $suffixe)
            ->setTotalTTC(7.0)
            ->setFraisLivraison(0.0)
            ->setStatut(CommandeStatut::PAYEE);
        $commande->setInvite($this->marque . $suffixe . '@exemple.invalid', 'Invité ' . $suffixe, null);
        $jeton = $commande->creerJetonSuivi($creeLe, $jours);
        $this->em()->persist($commande);
        $this->em()->flush();

        return [$commande, $jeton];
    }

    public function testParcoursCompletSansCompte(): void
    {
        $this->demarrer(true);
        $produit = $this->cookie();
        $email = $this->marque . '@exemple.invalid';

        $this->ajouterAuPanier($produit, 2);
        $this->navigateur->request('GET', '/paiement');
        $this->assertSelectorExists('#lien-invite', 'La page de paiement propose la commande sans compte');

        $page = $this->navigateur->request('GET', '/paiement/invite');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#recap-allergenes', $this->marque . ' Cookie');
        $modes = $page->filter('input[name="commande_invite[mode]"]')->each(static fn ($n) => $n->attr('value'));
        $this->assertNotEmpty($modes);

        // E-mail invalide : refus (422), aucune commande créée, rien envoyé à Stripe
        $formulaire = $page->selectButton('btnPayerInvite')->form();
        $valeurs = [
            'commande_invite[email]' => 'pas-un-email',
            'commande_invite[prenom]' => 'Camille',
            'commande_invite[nom]' => 'Essai',
            'commande_invite[mode]' => $modes[0],
            'commande_invite[rue]' => '1 rue de la Paix',
            'commande_invite[codePostal]' => '75002',
            'commande_invite[ville]' => 'Paris',
            'commande_invite[cgv]' => '1',
            'commande_invite[allergenes]' => '1',
        ];
        $this->navigateur->submit($formulaire, $valeurs);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.erreur-champ', 'n\'est pas valide');
        $this->assertSame([], FauxStripeCheckout::$sessions);

        // Formulaire complet : redirection vers la page de paiement Stripe
        $valeurs['commande_invite[email]'] = $email;
        $this->navigateur->submit($formulaire, $valeurs);
        $this->assertResponseStatusCodeSame(303);
        $this->assertStringStartsWith('https://checkout.stripe.test/', (string) $this->navigateur->getResponse()->headers->get('Location'));

        $commande = $this->em()->getRepository(Commande::class)->findOneBy(['emailInvite' => $email]);
        $this->assertNotNull($commande);
        $this->assertTrue($commande->isInvite());
        $this->assertNull($commande->getUser());
        $this->assertSame(CommandeStatut::EN_ATTENTE, $commande->getStatut());
        $this->assertSame('Camille Essai', $commande->getNomClient());
        $this->assertNull($commande->getJetonSuiviEmpreinte(), 'Pas de lien de suivi avant le paiement');

        $parametres = FauxStripeCheckout::$sessions[0];
        $this->assertSame($email, $parametres['customer_email']);
        $this->assertSame((string) $commande->getId(), (string) $parametres['client_reference_id']);
        $this->assertSame(700, array_sum(array_map(static fn ($l) => $l['price_data']['unit_amount'] * $l['quantity'], array_filter($parametres['line_items'], static fn ($l) => !str_contains((string) ($l['price_data']['product_data']['name'] ?? ''), 'ivraison')))), 'Montant calculé côté serveur');

        // La page de retour interroge l'état : autorisée pour la session qui a passé la commande
        $this->navigateur->request('GET', '/paiement/etat', ['session_id' => $commande->getStripeSessionId()]);
        $this->assertResponseIsSuccessful();

        // Paiement confirmé par Stripe : commande payée, e-mail de confirmation AVEC lien de suivi
        [$code, $statut] = $this->evenementStripe('checkout.session.completed', $this->sessionPayee($commande, 'pi_' . $this->marque));
        $this->assertSame(200, $code);
        $this->assertSame(PaiementCommandeService::PAYEE, $statut);

        $mails = array_values(array_filter($this->getMailerMessages(), static fn ($m): bool => $m instanceof Email && $m->getTo()[0]->getAddress() === $email));
        $this->assertCount(1, $mails, 'Un seul e-mail de confirmation à l\'invité');
        $this->assertMatchesRegularExpression('#/commande/suivi/([A-Za-z0-9_-]{40,})#', (string) $mails[0]->getHtmlBody());
        preg_match('#(/commande/suivi/[A-Za-z0-9_-]{40,})#', (string) $mails[0]->getHtmlBody(), $lien);
        $this->assertNotEmpty($mails[0]->getAttachments(), 'Facture jointe');

        $relue = $this->relire(Commande::class, $commande->getId());
        $this->assertSame(CommandeStatut::PAYEE, $relue->getStatut());
        $this->assertSame(8, $this->relire(Produit::class, $produit->getId())->getStock());
        $this->assertNotNull($relue->getJetonSuiviEmpreinte());
        $this->assertStringNotContainsString($relue->getJetonSuiviEmpreinte(), $lien[1], 'Seule l\'empreinte est en base, jamais le jeton');
        $joursRestants = (new \DateTimeImmutable())->diff($relue->getJetonSuiviExpireLe())->days;
        $this->assertContains($joursRestants, [TraitementEvenementStripe::JOURS_SUIVI_INVITE - 1, TraitementEvenementStripe::JOURS_SUIVI_INVITE]);

        // Lien de suivi : page en lecture seule, sans session (autre navigateur), jamais en cache ni indexée
        $this->navigateur->getCookieJar()->clear();
        $this->navigateur->request('GET', $lien[1]);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', $commande->getNumeroCommande());
        $this->assertSelectorNotExists('.compte-sous-page form');
        $this->assertSelectorNotExists('a[href*="/facture/"]');
        $reponse = $this->navigateur->getResponse();
        $this->assertStringContainsString('no-store', (string) $reponse->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $reponse->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('noindex', (string) $reponse->headers->get('X-Robots-Tag'));

        // Un autre navigateur ne lit pas l'état du paiement de cette commande
        $this->navigateur->request('GET', '/paiement/etat', ['session_id' => $commande->getStripeSessionId()]);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testLienInvalideOuExpireRefuseEtAucuneAutreCommandeVisible(): void
    {
        $this->demarrer(true);
        $maintenant = new \DateTimeImmutable();
        [$a, $jetonA] = $this->commandeInvite('A', $maintenant);
        [$b] = $this->commandeInvite('B', $maintenant);
        [, $jetonExpire] = $this->commandeInvite('C', $maintenant->modify('-61 days'));

        // Lien valide : la commande A, et rien de la commande B
        $this->navigateur->request('GET', '/commande/suivi/' . $jetonA);
        $this->assertResponseIsSuccessful();
        $contenu = (string) $this->navigateur->getResponse()->getContent();
        $this->assertStringContainsString($a->getNumeroCommande(), $contenu);
        $this->assertStringNotContainsString($b->getNumeroCommande(), $contenu);
        $this->assertStringNotContainsString((string) $b->getEmailInvite(), $contenu);

        // Expiré, inconnu, modifié d'un caractère, trop court : 404 sans rien révéler
        $faux = substr($jetonA, 0, -1) . ($jetonA[-1] === 'A' ? 'B' : 'A');
        foreach ([$jetonExpire, rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), $faux] as $jeton) {
            $this->navigateur->request('GET', '/commande/suivi/' . $jeton);
            $this->assertResponseStatusCodeSame(404);
            $this->assertStringNotContainsString($this->marque, (string) $this->navigateur->getResponse()->getContent());
        }
        $this->navigateur->request('GET', '/commande/suivi/court');
        $this->assertResponseStatusCodeSame(404);

        // Une commande AVEC compte n'est jamais ouverte par un lien de suivi (même avec un jeton enregistré)
        $client = (new User())->setEmail($this->marque . 'compte@exemple.invalid')->setNom('Essai')->setPrenom('Camille')->setRoles(['ROLE_USER'])->setPassword('!');
        $avecCompte = (new Commande())->setNumeroCommande($this->marque . '-D')->setUser($client)->setTotalTTC(7.0)->setFraisLivraison(0.0);
        $jetonCompte = $avecCompte->creerJetonSuivi($maintenant, 60);
        $this->em()->persist($client);
        $this->em()->persist($avecCompte);
        $this->em()->flush();
        $this->navigateur->request('GET', '/commande/suivi/' . $jetonCompte);
        $this->assertResponseStatusCodeSame(404);

        // La page de confirmation de retour de Stripe n'ouvre pas une commande invité d'une autre session
        $this->navigateur->request('GET', '/paiement/success-stripe', ['session_id' => 'cs_inexistante']);
        $this->assertResponseRedirects();
    }

    public function testFonctionDesactiveeAucunAchatSansCompte(): void
    {
        $this->demarrer(false);
        $produit = $this->cookie();
        $this->ajouterAuPanier($produit, 1);

        $this->navigateur->request('GET', '/paiement');
        $this->assertSelectorNotExists('#lien-invite');
        $this->navigateur->request('GET', '/paiement/invite');
        $this->assertResponseStatusCodeSame(404);
        $this->navigateur->request('POST', '/paiement/invite', ['commande_invite' => ['email' => $this->marque . '@exemple.invalid']]);
        $this->assertResponseStatusCodeSame(404);
        $this->assertNull($this->em()->getRepository(Commande::class)->findOneBy(['emailInvite' => $this->marque . '@exemple.invalid']));
    }
}
