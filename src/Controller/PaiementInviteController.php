<?php

namespace App\Controller;

use App\Entity\Adresse;
use App\Entity\Commande;
use App\Entity\User;
use App\Enum\ModeLivraison;
use App\Form\CommandeInviteType;
use App\Repository\CommandeRepository;
use App\Security\GardeDemo;
use App\Service\CommandeService;
use App\Service\DelaisLivraison;
use App\Service\FraisLivraisonService;
use App\Service\LancementPaiement;
use App\Service\PanierService;
use App\Service\StockCookiesService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Commande SANS COMPTE (achat invité, plan n° 43/44), activable par la fonction « achat_invite » (Paramètres de la
 * boutique ou BOUTIQUE_FONCTION_ACHAT_INVITE), toujours fermée en mode démonstration (GardeDemo).
 *
 * - /paiement/invite : formulaire sans JavaScript (e-mail obligatoire, coordonnées, mode, adresse en livraison),
 *   mêmes contrôles et même calcul de montant que pour un client connecté (LancementPaiement), puis redirection
 *   vers la page de paiement Stripe. Le compte reste proposé à côté.
 * - /commande/suivi/{jeton} : page de suivi EN LECTURE SEULE, ouverte par le lien de l'e-mail de confirmation
 *   (jeton aléatoire de 256 bits, seule son empreinte est en base, valable TraitementEvenementStripe::JOURS_SUIVI_INVITE jours, créé au paiement). Lien invalide ou
 *   expiré : 404, sans dire si la commande existe.
 */
final class PaiementInviteController extends AbstractController
{
    /** Session : commande sans compte en cours de paiement (page de confirmation au retour de Stripe). */
    public const SESSION_COMMANDE = 'commande_invite_id';

    #[Route('/paiement/invite', name: 'app_paiement_invite', methods: ['GET', 'POST'])]
    public function commander(
        Request $request,
        GardeDemo $garde,
        PanierService $panierService,
        FraisLivraisonService $frais,
        StockCookiesService $stockCookies,
        CommandeService $commandes,
        LancementPaiement $lancement,
        DelaisLivraison $delais,
        RateLimiterFactory $paiementSessionLimiter,
        LoggerInterface $logger,
        #[Autowire(expression: 'service("parametres_boutique").retrait()')] array $retrait,
    ): Response {
        if (!$garde->achatInviteOuvert()) {
            throw $this->createNotFoundException();
        }
        if ($this->getUser() instanceof User) {
            return $this->redirectToRoute('app_paiement');
        }

        $lignes = $panierService->lignesSession();
        if ($lignes === []) {
            $this->addFlash('warning', 'Votre panier est vide !');

            return $this->redirectToRoute('app_panier_index');
        }

        $formulaire = $this->createForm(CommandeInviteType::class, null, ['modes' => $frais->modesDisponibles(), 'mode_defaut' => $frais->modeParDefaut()]);
        $formulaire->handleRequest($request);
        $erreur = null;

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            /** @var array{email: string, prenom: string, nom: string, telephone: ?string, mode: string, rue: ?string, complement: ?string, codePostal: ?string, ville: ?string} $d */
            $d = $formulaire->getData();
            $mode = ModeLivraison::tryFrom($d['mode']);
            $limite = $paiementSessionLimiter->create('invite-' . ($request->getClientIp() ?? 'inconnue'))->consume();
            $problemes = [
                ...$stockCookies->verifierPrix($lignes),
                ...$stockCookies->verifierBoxes($lignes),
                ...$stockCookies->verifier($stockCookies->besoinsDepuisPanier($lignes)),
            ];

            if (!$limite->isAccepted()) {
                $erreur = 'Trop de tentatives de paiement en peu de temps. Merci de patienter quelques minutes avant de réessayer.';
            } elseif ($mode === null || !$frais->estDisponible($mode->value)) {
                $erreur = 'Ce mode de réception n\'est pas proposé pour le moment.';
            } elseif ($problemes !== []) {
                $erreur = implode("\n", $problemes);
            } else {
                $nom = trim($d['prenom'] . ' ' . $d['nom']);
                $telephone = trim((string) ($d['telephone'] ?? '')) ?: null;
                $adresse = $mode === ModeLivraison::LIVRAISON
                    ? (new Adresse())->setNom('Livraison')->setRue(trim((string) $d['rue']))->setComplement(trim((string) $d['complement']) ?: null)
                        ->setCodePostal(trim((string) $d['codePostal']))->setVille(trim((string) $d['ville']))->setPays('France')
                    : null;

                try {
                    $commande = $commandes->creerCommandeInvite($d['email'], $nom, $telephone);
                    $session = $lancement->lancer(
                        $commande,
                        $lignes,
                        $mode,
                        $adresse,
                        $nom,
                        $telephone,
                        (string) $commande->getEmailInvite(),
                        $this->generateUrl('app_paiement_invite', [], UrlGeneratorInterface::ABSOLUTE_URL)
                    );
                    $request->getSession()->set(self::SESSION_COMMANDE, $commande->getId());

                    return $this->redirect((string) $session->url, Response::HTTP_SEE_OTHER);
                } catch (\Throwable $e) {
                    $logger->error('Création de la session de paiement (commande sans compte) en échec.', ['erreur' => $e->getMessage(), 'classe' => $e::class]);
                    $erreur = 'Une erreur est survenue lors de la création du paiement. Merci de réessayer dans un instant.';
                }
            }
        }

        $sousTotalCentimes = 0;
        foreach ($lignes as $ligne) {
            $sousTotalCentimes += LancementPaiement::enCentimes($ligne->getPrixUnitaire()) * (int) $ligne->getQuantite();
        }

        return $this->render('Page/paiement_invite.html.twig', [
            'formulaire' => $formulaire,
            'erreur' => $erreur,
            'lignes' => $lignes,
            'sous_total' => $sousTotalCentimes / 100,
            'frais_livraison' => $frais->calculer($sousTotalCentimes, FraisLivraisonService::MODE_LIVRAISON) / 100,
            'transporteur' => $frais->transporteur(),
            'livraison_estimee' => $delais->phrase(new \DateTimeImmutable()),
            'retrait' => $retrait,
        ], new Response(null, $formulaire->isSubmitted() && ($erreur !== null || !$formulaire->isValid()) ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/commande/suivi/{jeton}', name: 'app_commande_suivi', requirements: ['jeton' => '[A-Za-z0-9_-]{20,100}'], methods: ['GET'])]
    public function suivi(string $jeton, CommandeRepository $commandes, #[Autowire(expression: 'service("parametres_boutique").retrait()')] array $retrait): Response
    {
        $commande = $commandes->findOneBy(['jetonSuiviEmpreinte' => Commande::empreinteJeton($jeton)]);
        $valide = $commande !== null && $commande->isInvite() && $commande->jetonSuiviValide($jeton, new \DateTimeImmutable());

        $reponse = $valide
            ? $this->render('compte/commande.html.twig', ['commande' => $commande, 'retrait' => $retrait, 'invite' => true])
            : $this->render('compte/suivi_invalide.html.twig', [], new Response(null, Response::HTTP_NOT_FOUND));

        // Le jeton est dans l'adresse : jamais mis en cache, jamais transmis à un autre site, jamais indexé
        $reponse->headers->set('Cache-Control', 'no-store, private');
        $reponse->headers->set('Referrer-Policy', 'no-referrer');
        $reponse->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $reponse;
    }
}
