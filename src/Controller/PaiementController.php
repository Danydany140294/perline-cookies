<?php

namespace App\Controller;

use App\Entity\CompositionBoxPersonnalisable;
use App\Entity\User;
use App\Entity\LigneCommande;
use App\Enum\CommandeStatut;
use App\Enum\ModeLivraison;
use App\Repository\AdresseRepository;
use App\Repository\CommandeRepository;
use App\Repository\PanierRepository;
use App\Repository\LignePanierRepository;
use App\Security\JetonPanier;
use App\Service\CommandeService;
use App\Service\CalculTva;
use App\Service\DelaisLivraison;
use App\Service\FraisLivraisonService;
use App\Service\StockCookiesService;
use App\Service\ZoneLivraison;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class PaiementController extends AbstractController
{
    use TargetPathTrait; // ← ajouter cette ligne

    private string $stripeSecretKey;

    public function __construct(
        private FraisLivraisonService $fraisLivraisonService,
        private ZoneLivraison $zoneLivraison,
        private DelaisLivraison $delaisLivraison,
        private CalculTva $calculTva,
        #[Autowire(expression: 'service("parametres_boutique").retrait()')] private array $retrait
    )
    {
        $this->stripeSecretKey = $_ENV['STRIPE_SECRET_KEY'] ?? '';
        \Stripe\Stripe::setApiKey($this->stripeSecretKey);
    }

    /** Convertit un prix en euros (float) en centimes (int), arrondi correctement. */
    private function enCentimes(float $euros): int
    {
        return (int) round($euros * 100);
    }

    #[Route('/paiement', name: 'app_paiement')]
    public function index(
    PanierRepository $panierRepo,
    LignePanierRepository $lignePanierRepo,
    AdresseRepository $adresseRepo,
    Request $request,
    \App\Service\PanierService $panierService
): Response
    {
       if (!$this->getUser() instanceof User) {
    // Visiteur : la page de paiement s'ouvre sur l'étape « Mes informations » (créer son compte ici, ou se
    // connecter) ; la suite (adresse, paiement) n'apparaît qu'une fois connecté. Panier vide : retour au panier.
    if ($panierService->estVide()) {
        $this->addFlash('warning', 'Votre panier est vide !');
        return $this->redirectToRoute('app_panier_index');
    }
    // Après une connexion depuis cette page, retour au paiement (le panier de la session est repris)
    $this->saveTargetPath($request->getSession(), 'main', $this->generateUrl('app_paiement'));

    return $this->render('Page/paiement.html.twig', [
        'show_success_modal' => false,
        'anonyme' => true,
        'modes_disponibles' => $this->fraisLivraisonService->modesDisponibles(),
        'transporteur' => $this->fraisLivraisonService->transporteur(),
        'retrait' => $this->retrait,
        'livraison_estimee' => $this->delaisLivraison->phrase(new \DateTimeImmutable()),
        'jours_expedition' => $this->delaisLivraison->joursExpeditionTexte(),
    ]);
}
    $user = $this->getUser();
    $panierService->migrerSessionVersBDD($user);

        $session = $this->container->get('request_stack')->getSession();
       
        $sousTotalCentimes = 0;
        $panierData = [
            'lignes' => [],
            'total' => 0,
            'nombre_articles' => 0,
            'is_empty' => true
        ];

        {
            $panier = $panierRepo->findOneBy(['user' => $user]);

            if ($panier) {
                $lignes = $lignePanierRepo->findBy(['panier' => $panier]);
                $total = 0;
                $nbArticles = 0;
                $sousTotalCentimes = 0;

                foreach ($lignes as $ligne) {
                    $total += $ligne->getSousTotal();
                    $nbArticles += $ligne->getQuantite();
                    $sousTotalCentimes += $this->enCentimes($ligne->getPrixUnitaire()) * $ligne->getQuantite();
                }

                $panierData = [
                    'lignes' => $lignes,
                    'total' => $total,
                    'nombre_articles' => $nbArticles,
                    'is_empty' => empty($lignes)
                ];
            }
        }

        if ($panierData['is_empty']) {
            $this->addFlash('warning', 'Votre panier est vide !');
            return $this->redirectToRoute('app_panier_index');
        }

        // Frais calculés par le service (centimes), convertis en euros pour l'affichage (livraison à domicile)
        $fraisCentimes = $this->fraisLivraisonService->calculer(
            $sousTotalCentimes,
            FraisLivraisonService::MODE_LIVRAISON
        );
        $fraisLivraison = $fraisCentimes / 100;
        $totalFinal = ($sousTotalCentimes + $fraisCentimes) / 100;
        $resteGratuite = max(0, $this->fraisLivraisonService->seuilGratuiteCentimes() - $sousTotalCentimes) / 100;
        $totalRetrait = $sousTotalCentimes / 100; // retrait : frais à 0 €
        $stripePublicKey = $_ENV['STRIPE_PUBLIC_KEY'] ?? '';

        // ✅ Récupérer les adresses de l'user (par défaut en premier)
        $adresses = $adresseRepo->findBy(['user' => $user], ['parDefaut' => 'DESC']);

        // Adresses hors zone (Corse, outre-mer, étranger...) : non sélectionnables, avec la raison affichée
        $adressesNonDesservies = [];
        foreach ($adresses as $adresse) {
            $message = $this->zoneLivraison->messageNonDesservie($adresse->getCodePostal(), $adresse->getPays());
            if ($message !== null) {
                $adressesNonDesservies[$adresse->getId()] = $message;
            }
        }

        // Nouvelle adresse saisie directement sur la page de paiement (retour au paiement après l'enregistrement)
        $nouvelleAdresse = (new \App\Entity\Adresse())->setUser($user);
        $formAdresse = $this->createForm(\App\Form\AdresseType::class, $nouvelleAdresse, [
            'action' => $this->generateUrl('app_adresses_index', ['depuis' => 'paiement']),
        ]);

        return $this->render('Page/paiement.html.twig', [
            'show_success_modal' => false,
            'anonyme' => false,
            'form_adresse' => $formAdresse->createView(),
            'panier' => $panierData,
            'frais_livraison' => $fraisLivraison,
            'total_final' => $totalFinal,
            'total_retrait' => $totalRetrait,
            'retrait' => $this->retrait,
            'stripe_public_key' => $stripePublicKey,
            'adresses' => $adresses,
            'adresses_non_desservies' => $adressesNonDesservies,
            'livraison_possible' => count($adressesNonDesservies) < count($adresses),
            'modes_disponibles' => $this->fraisLivraisonService->modesDisponibles(),
            'mode_defaut' => $this->fraisLivraisonService->modeParDefaut(),
            'transporteur' => $this->fraisLivraisonService->transporteur(),
            'reste_gratuite' => $resteGratuite,
            'livraison_estimee' => $this->delaisLivraison->phrase(new \DateTimeImmutable()),
            'jours_expedition' => $this->delaisLivraison->joursExpeditionTexte(),
        ]);
    }

    #[Route('/paiement/create-checkout-session', name: 'app_paiement_create_session', methods: ['POST'])]
    public function createCheckoutSession(
        Request $request,
        PanierRepository $panierRepo,
        LignePanierRepository $lignePanierRepo,
        CommandeService $commandeService,
        AdresseRepository $adresseRepo,
        StockCookiesService $stockCookies,
        EntityManagerInterface $em,
        LoggerInterface $logger,
        JetonPanier $jetonPanier,
        RateLimiterFactory $paiementSessionLimiter
    ): JsonResponse
    {
        // Jeton anti-CSRF (envoyé par paiement.js) : sans lui, rien n'est créé
        if (!$jetonPanier->estValide($request)) {
            return $jetonPanier->refus($request);
        }

        // Compte obligatoire pour payer (achat invité : prévu plus tard, avec e-mail et lien de suivi).
        $user = $this->getUser();
        if (!$user instanceof User) {
            $this->saveTargetPath($request->getSession(), 'main', $this->generateUrl('app_panier_index'));

            return new JsonResponse([
                'error' => 'Connectez-vous pour finaliser votre commande.',
                'redirect' => $this->generateUrl('app_login'),
            ], 401);
        }

        // Limite de débit par client : chaque appel crée une commande « En attente » et une session Stripe
        $limite = $paiementSessionLimiter->create('client-' . $user->getId())->consume();
        if (!$limite->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Trop de tentatives de paiement en peu de temps. Merci de patienter quelques minutes avant de réessayer.'],
                429,
                ['Retry-After' => (string) max(1, $limite->getRetryAfter()->getTimestamp() - time())]
            );
        }

        // Mode choisi par le client (jamais fait confiance à autre chose que les deux valeurs connues)
        $donnees = json_decode($request->getContent(), true);
        $mode = ModeLivraison::tryFrom((string) ($donnees['mode'] ?? ModeLivraison::LIVRAISON->value));
        if ($mode === null) {
            return new JsonResponse(['error' => 'Mode de livraison invalide'], 400);
        }

        // Seuls les modes proposés (configuration) sont acceptés
        if (!$this->fraisLivraisonService->estDisponible($mode->value)) {
            return new JsonResponse(['error' => 'Ce mode de réception n\'est pas proposé pour le moment.'], 400);
        }

        // Le client confirme avoir vérifié les allergènes de ses articles (case obligatoire de l'étape « Paiement »)
        if (true !== ($donnees['allergenes_verifies'] ?? false)) {
            return new JsonResponse(['error' => 'Cochez la case « J\'ai vérifié les allergènes de mes articles » pour payer.', 'allergenes' => true], 400);
        }

        // Livraison : une adresse du client est obligatoire. Retrait : aucune adresse.
        $adresse = null;
        if ($mode === ModeLivraison::LIVRAISON) {
            $adresseId = $request->getSession()->get('adresse_livraison_id');
            $adresse = $adresseId ? $adresseRepo->find($adresseId) : null;

            if ($adresse === null || $adresse->getUser()?->getId() !== $user->getId()) {
                return new JsonResponse(['error' => 'Veuillez choisir une adresse de livraison.'], 400);
            }

            // Zone desservie : France métropolitaine hors Corse (vérifié ICI, jamais seulement dans le navigateur)
            $nonDesservie = $this->zoneLivraison->messageNonDesservie($adresse->getCodePostal(), $adresse->getPays());
            if ($nonDesservie !== null) {
                return new JsonResponse(['error' => $nonDesservie, 'adresse_non_desservie' => true], 400);
            }
        }

        $commande = null; // commande « En attente » créée pour le client connecté

        try {
            $lineItems = [];
            $panier = $panierRepo->findOneBy(['user' => $user]);

            if (!$panier) {
                return new JsonResponse(['error' => 'Panier introuvable'], 404);
            }

            $lignes = $lignePanierRepo->findBy(['panier' => $panier]);

            if (empty($lignes)) {
                return new JsonResponse(['error' => 'Votre panier est vide'], 400);
            }

            // Boxes encore vendables, puis stock : cookies seuls + cookies des boxes classiques + box perso, cumulés.
            // Blocage AVANT toute création de commande, avec le détail du cookie en cause.
            $problemesStock = [
                ...$stockCookies->verifierPrix($lignes),
                ...$stockCookies->verifierBoxes($lignes),
                ...$stockCookies->verifier($stockCookies->besoinsDepuisPanier($lignes)),
            ];
            if ($problemesStock !== []) {
                return new JsonResponse([
                    'error' => implode("\n", $problemesStock),
                    'stock_insuffisant' => $problemesStock,
                ], 409);
            }

            // Commande « En attente » : lignes figées au moment où le client va payer.
            // Le webhook comparera le montant payé à CETTE commande, pas au panier du moment.
            $commande = $commandeService->creerCommande($user);
            $commande->setModeLivraison($mode);
            if ($adresse !== null) {
                // Adresse COPIÉE dans la commande : la modifier ou la supprimer plus tard ne l'affecte jamais
                $commande->figerAdresse($adresse, $user->getNomComplet(), $adresse->getTelephone() ?: $user->getTelephone());

                // Période de livraison annoncée au client : mémorisée, pour l'e-mail et le compte (elle ne bouge plus ensuite)
                $estimation = $this->delaisLivraison->estimer(new \DateTimeImmutable());
                $commande->setLivraisonEstimee($estimation['debut'], $estimation['fin']);
            }

            foreach ($lignes as $ligne) {
                $lineItems[] = [
                    'price_data' => [
                        'currency' => 'eur',
                        'product_data' => ['name' => $ligne->getNomArticle()],
                        'unit_amount' => $this->enCentimes($ligne->getPrixUnitaire()),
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

            // ✅ Frais de livraison : même service que l'affichage, ajoutés au montant Stripe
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

            // ✅ Enregistrer la commande « En attente » (total = articles + livraison, en euros)
            //    pour obtenir son id, transmis à Stripe via client_reference_id.
            {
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
                $em->persist($commande);
                $em->flush();
            }

            $parametresStripe = [
                'payment_method_types' => ['card'],
                'line_items' => $lineItems,
                'mode' => 'payment',
                'success_url' => $this->generateUrl('app_paiement_success_stripe', [], UrlGeneratorInterface::ABSOLUTE_URL) . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $this->generateUrl('app_panier_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
                'customer_email' => $user->getEmail(),
            ];

            {
                $parametresStripe['client_reference_id'] = (string) $commande->getId();
            }

            try {
                $checkoutSession = \Stripe\Checkout\Session::create($parametresStripe);
            } catch (\Throwable $e) {
                // Stripe a refusé : la commande « En attente » ne servirait à rien.
                if ($commande !== null) {
                    $em->remove($commande);
                    $em->flush();
                }
                throw $e;
            }

            $commande->setStripeSessionId($checkoutSession->id);
            $em->flush();

            return new JsonResponse(['sessionId' => $checkoutSession->id]);

        } catch (\Exception $e) {
            // Le détail technique (SQL, Stripe...) va dans les logs, jamais au navigateur du client
            $logger->error('Création de la session de paiement en échec.', ['erreur' => $e->getMessage(), 'classe' => $e::class]);

            return new JsonResponse(['error' => 'Une erreur est survenue lors de la création du paiement. Merci de réessayer dans un instant.'], 500);
        }
    }

    // ✅ successStripe — affichage uniquement, la commande est créée par le webhook
    #[Route('/paiement/success-stripe', name: 'app_paiement_success_stripe')]
    public function successStripe(
        Request $request,
        CommandeRepository $commandeRepo,
        EntityManagerInterface $em,
        \App\Service\PaiementCommandeService $paiementCommandeService
    ): Response
    {
        $sessionId = $request->query->get('session_id');

        if (!$sessionId) {
            $this->addFlash('error', 'Session de paiement invalide');
            return $this->redirectToRoute('app_home');
        }

        $session = $this->container->get('request_stack')->getSession();
        $session->remove('panier');

        // Attendre au plus 2 secondes que le webhook confirme (la page se met ensuite à jour toute seule)
        $commande = null;
        for ($i = 0; $i < 2; $i++) {
            $commande = $commandeRepo->findOneBy(['stripeSessionId' => $sessionId]);
            if ($commande) {
                // La commande « En attente » existe dès la création du paiement : on attend
                // que le webhook l'ait fait passer à « Payée » (ou « À vérifier »).
                $em->refresh($commande);
                if ($commande->getStatut() !== CommandeStatut::EN_ATTENTE) {
                    break;
                }
            }
            sleep(1);
        }

        // Une commande rattachée à un compte n'est visible que par son propriétaire.
        // Toute commande a désormais un propriétaire (compte obligatoire pour payer) :
        // une commande sans propriétaire est donc refusée aussi.
        $proprietaire = $commande?->getUser();
        if ($commande !== null && ($proprietaire === null || $proprietaire !== $this->getUser())) {
            $this->addFlash('error', 'Cette commande ne vous appartient pas.');
            return $this->redirectToRoute('app_home');
        }

        // ✅ Nettoyer l'adresse de session
        $session->remove('adresse_livraison_id');

        // Toujours la page de confirmation (jamais l'accueil avec un bandeau). Message positif ; « paiement
        // reçu » n'apparaît que lorsque Stripe l'a vraiment confirmé (la page interroge l'état toute seule).
        if ($commande) {
            // Les articles de la commande quittent le panier dès le retour (le webhook ne les retirera pas une 2e fois)
            if ($commande->getStatut() === CommandeStatut::EN_ATTENTE) {
                $paiementCommandeService->retirerDuPanierAuRetour($commande);
            }

            return $this->render('Page/paiement.html.twig', [
                'show_success_modal' => true,
                'etat' => self::etatPaiement($commande->getStatut()),
                'session_id' => $sessionId,
                'commande' => [
                    'numero' => $commande->getNumeroCommande(),
                    'total' => $commande->getTotalTTC(),
                    'date' => $commande->getDateCommande(),
                    'email' => $commande->getUser()?->getEmail(),
                ],
            ]);
        }

        return $this->redirectToRoute('app_home');
    }

    /** État du paiement montré au client : payee (Stripe a confirmé), attente (pas encore), echec (paiement non abouti). */
    public static function etatPaiement(?CommandeStatut $statut): string
    {
        return match ($statut) {
            CommandeStatut::EN_ATTENTE, CommandeStatut::A_VERIFIER, null => 'attente',
            CommandeStatut::ANNULEE => 'echec',
            default => 'payee',
        };
    }

    /** Mise à jour de la page de confirmation : état du paiement d'une commande du client connecté (jamais celle d'un autre). */
    #[Route('/paiement/etat', name: 'app_paiement_etat', methods: ['GET'])]
    public function etat(Request $request, CommandeRepository $commandeRepo): JsonResponse
    {
        $commande = $commandeRepo->findOneBy(['stripeSessionId' => (string) $request->query->get('session_id')]);
        if ($commande === null || $commande->getUser() === null || $commande->getUser() !== $this->getUser()) {
            return new JsonResponse(['etat' => 'inconnu'], 404);
        }

        return new JsonResponse(['etat' => self::etatPaiement($commande->getStatut())]);
    }

    #[Route('/clear-commande-session', name: 'app_clear_commande_session', methods: ['POST'])]
    public function clearCommandeSession(): JsonResponse
    {
        $session = $this->container->get('request_stack')->getSession();
        $session->remove('commande_success');
        return new JsonResponse(['success' => true]);
    }

    // ✅ Sauvegarder l'adresse choisie en session
    #[Route('/paiement/choisir-adresse', name: 'app_paiement_choisir_adresse', methods: ['POST'])]
    public function choisirAdresse(Request $request, AdresseRepository $adresseRepo, JetonPanier $jetonPanier): JsonResponse
    {
        if (!$jetonPanier->estValide($request)) {
            return $jetonPanier->refus($request);
        }

        $data = json_decode($request->getContent(), true);
        $adresseId = $data['adresse_id'] ?? null;

        if (!$adresseId) {
            return new JsonResponse(['error' => 'Adresse invalide'], 400);
        }

        // L'adresse doit appartenir au client connecté et se trouver dans la zone desservie
        $adresse = $adresseRepo->find($adresseId);
        if ($adresse === null || $adresse->getUser() !== $this->getUser()) {
            return new JsonResponse(['error' => 'Adresse invalide'], 400);
        }
        if (($nonDesservie = $this->zoneLivraison->messageNonDesservie($adresse->getCodePostal(), $adresse->getPays())) !== null) {
            return new JsonResponse(['error' => $nonDesservie], 400);
        }

        $session = $this->container->get('request_stack')->getSession();
        $session->set('adresse_livraison_id', $adresseId);

        return new JsonResponse(['success' => true]);
    }
}
