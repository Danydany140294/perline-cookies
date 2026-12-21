<?php

namespace App\Security;

use App\Entity\User;
use App\Service\IdentiteBoutique;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Comptes de démonstration du site vitrine : on peut tout essayer, sauf ce qui changerait le site pour les visiteurs
 * suivants ou ce qui est irréversible.
 *
 * - ROLE_ADMIN_DEMO voit toute l'administration (commandes, statuts, stock, cookies, boxes, tuiles, FAQ, admin mobile),
 *   mais ne peut ni enregistrer les paramètres de la boutique, ni modifier les utilisateurs, ni rien supprimer.
 * - Tout compte de démonstration (ROLE_ADMIN_DEMO ou ROLE_CLIENT_DEMO) garde son mot de passe et son e-mail, et ne peut
 *   pas supprimer son compte : sinon le visiteur suivant ne pourrait plus se connecter.
 * - En mode démo, personne ne peut créer de compte (page d'inscription, création de compte au paiement) ni commander
 *   sans compte (achat invité, qui collecte aussi un e-mail et une adresse) : la démo
 *   publique ne collecte aucune donnée réelle (minimisation des données, RGPD), donc l'admin démo ne peut jamais voir
 *   les données d'un vrai visiteur. Seuls les tests de bout en bout rouvrent l'inscription
 *   (DEMO_INSCRIPTIONS_OUVERTES=1, fixé par tests/e2e/run.mjs).
 *
 * Toute tentative est arrêtée avant d'atteindre le contrôleur, avec un message (« Action désactivée en démonstration. »).
 * Les données d'essai sont remises à neuf chaque nuit (app:demo:reinitialiser).
 */
final class GardeDemo implements EventSubscriberInterface
{
    public const ROLE_ADMIN_DEMO = 'ROLE_ADMIN_DEMO';
    public const ROLE_CLIENT_DEMO = 'ROLE_CLIENT_DEMO';
    public const MESSAGE = 'Action désactivée en démonstration.';
    public const MESSAGE_INSCRIPTION = 'Inscription désactivée en démonstration : connectez-vous avec le compte client de démonstration.';

    /** Pages du compte interdites en envoi à tout compte de démonstration (mot de passe, e-mail, suppression du compte). */
    private const ROUTES_COMPTE = ['app_compte_mot_de_passe', 'app_compte_email', 'app_compte_donnees'];

    /** Création de compte, fermée à tous en mode démo : page d'inscription et création de compte au paiement. */
    private const ROUTES_INSCRIPTION = ['app_register', 'app_paiement_creer_compte', 'app_paiement_creer_compte_jeton', self::ROUTE_INVITE];

    /** Commande sans compte (achat invité) : fermée en mode démo pour la même raison. */
    public const ROUTE_INVITE = 'app_paiement_invite';
    public const MESSAGE_INVITE = 'Commande sans compte désactivée en démonstration : connectez-vous avec le compte client de démonstration.';

    public function __construct(
        private Security $securite,
        private IdentiteBoutique $identite,
        #[Autowire('%env(bool:DEMO_INSCRIPTIONS_OUVERTES)%')]
        private bool $inscriptionsOuvertes,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le pare-feu (priorité 8) : l'utilisateur connecté est connu.
        return [KernelEvents::REQUEST => ['verifier', 5]];
    }

    public function verifier(RequestEvent $evenement): void
    {
        if (!$evenement->isMainRequest()) {
            return;
        }
        $requete = $evenement->getRequest();
        $route = (string) $requete->attributes->get('_route');

        // Création de compte : fermée à tous (visiteur ou connecté) en mode démo. Le mode démo n'est lu que pour ces routes.
        if (\in_array($route, self::ROUTES_INSCRIPTION, true)
            && self::inscriptionFermee($route, $this->identite->modeDemo(), $this->inscriptionsOuvertes)) {
            $evenement->setResponse(self::ROUTE_INVITE === $route
                ? $this->refuser($requete, self::MESSAGE_INVITE, '/paiement')
                : $this->refuser($requete, self::MESSAGE_INSCRIPTION, '/login'));

            return;
        }

        $utilisateur = $this->securite->getUser();
        if (!$utilisateur instanceof User) {
            return;
        }
        if (!self::estCompteDemo($utilisateur)) {
            return;
        }
        // Boutique réelle : les comptes de démonstration sont désactivés. Une session encore ouverte (l'administrateur
        // « démo » hérite de ROLE_ADMIN) est fermée tout de suite ; la connexion est refusée par VerifieEmailChecker.
        if (!$this->identite->modeDemo()) {
            $evenement->setResponse($this->securite->logout(false) ?? new RedirectResponse('/'));

            return;
        }
        $adminDemo = \in_array(self::ROLE_ADMIN_DEMO, $utilisateur->getRoles(), true);
        if (self::estInterdit($route, $requete->getMethod(), $adminDemo)) {
            $evenement->setResponse($this->refuser($requete));
        }
    }

    /** Compte de démonstration (administrateur « démo » ou client de démonstration) ? */
    public static function estCompteDemo(User $utilisateur): bool
    {
        $roles = $utilisateur->getRoles();

        return \in_array(self::ROLE_ADMIN_DEMO, $roles, true) || \in_array(self::ROLE_CLIENT_DEMO, $roles, true);
    }

    /** Règle seule, sans requête : testée directement. */
    public static function inscriptionFermee(string $route, bool $modeDemo, bool $inscriptionsOuvertes): bool
    {
        return $modeDemo && !$inscriptionsOuvertes && \in_array($route, self::ROUTES_INSCRIPTION, true);
    }

    /** Création de compte possible ? Même règle que le blocage : l'affichage ne propose jamais une porte fermée. */
    public function inscriptionOuverte(): bool
    {
        return !self::inscriptionFermee('app_register', $this->identite->modeDemo(), $this->inscriptionsOuvertes);
    }

    /** Commande sans compte proposée ? Fonction activée ET pas fermée par le mode démo. */
    public function achatInviteOuvert(): bool
    {
        return $this->identite->fonction('achat_invite')
            && !self::inscriptionFermee(self::ROUTE_INVITE, $this->identite->modeDemo(), $this->inscriptionsOuvertes);
    }

    /** Règle seule, sans requête : testée directement. */
    public static function estInterdit(string $route, string $methode, bool $adminDemo): bool
    {
        $envoi = !\in_array(strtoupper($methode), ['GET', 'HEAD', 'OPTIONS'], true);
        if ($envoi && \in_array($route, self::ROUTES_COMPTE, true)) {
            return true;
        }
        if (!$adminDemo) {
            return false;
        }
        if (str_ends_with($route, '_delete')) { // suppression d'une fiche ou suppression groupée (batch_delete)
            return true;
        }

        return $envoi && ('admin_parametres' === $route || str_starts_with($route, 'admin_dashboard_user_'));
    }

    private function refuser(Request $requete, string $message = self::MESSAGE, ?string $retourImpose = null): Response
    {
        $attendJson = $requete->isXmlHttpRequest()
            || str_contains((string) $requete->headers->get('Accept'), 'application/json')
            || 'json' === $requete->getContentTypeFormat();
        if ($attendJson) {
            return new JsonResponse(['success' => false, 'message' => $message, 'error' => $message], Response::HTTP_FORBIDDEN);
        }

        $session = $requete->hasSession() ? $requete->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('warning', $message);
        }
        if (null !== $retourImpose) {
            return new RedirectResponse($retourImpose);
        }
        $retour = (string) $requete->headers->get('referer');
        if ('' === $retour || !str_starts_with($retour, $requete->getSchemeAndHttpHost().'/')) {
            $retour = str_starts_with($requete->getPathInfo(), '/admin') ? '/admin' : '/';
        }

        return new RedirectResponse($retour);
    }
}
