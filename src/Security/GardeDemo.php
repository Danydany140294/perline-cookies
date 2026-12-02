<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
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
 *
 * Toute tentative est arrêtée avant d'atteindre le contrôleur, avec le message « Action désactivée en démonstration. ».
 * Les données d'essai sont remises à neuf chaque nuit (app:demo:reinitialiser).
 */
final class GardeDemo implements EventSubscriberInterface
{
    public const ROLE_ADMIN_DEMO = 'ROLE_ADMIN_DEMO';
    public const ROLE_CLIENT_DEMO = 'ROLE_CLIENT_DEMO';
    public const MESSAGE = 'Action désactivée en démonstration.';

    /** Pages du compte interdites en envoi à tout compte de démonstration (mot de passe, e-mail, suppression du compte). */
    private const ROUTES_COMPTE = ['app_compte_mot_de_passe', 'app_compte_email', 'app_compte_donnees'];

    public function __construct(private Security $securite)
    {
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
        $utilisateur = $this->securite->getUser();
        if (!$utilisateur instanceof User) {
            return;
        }
        $roles = $utilisateur->getRoles();
        $adminDemo = \in_array(self::ROLE_ADMIN_DEMO, $roles, true);
        if (!$adminDemo && !\in_array(self::ROLE_CLIENT_DEMO, $roles, true)) {
            return;
        }
        $requete = $evenement->getRequest();
        if (self::estInterdit((string) $requete->attributes->get('_route'), $requete->getMethod(), $adminDemo)) {
            $evenement->setResponse($this->refuser($requete));
        }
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

        return $envoi && ($route === 'admin_parametres' || str_starts_with($route, 'admin_dashboard_user_'));
    }

    private function refuser(Request $requete): Response
    {
        $attendJson = $requete->isXmlHttpRequest()
            || str_contains((string) $requete->headers->get('Accept'), 'application/json')
            || $requete->getContentTypeFormat() === 'json';
        if ($attendJson) {
            return new JsonResponse(['success' => false, 'message' => self::MESSAGE, 'error' => self::MESSAGE], Response::HTTP_FORBIDDEN);
        }

        $session = $requete->hasSession() ? $requete->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('warning', self::MESSAGE);
        }
        $retour = (string) $requete->headers->get('referer');
        if ($retour === '' || !str_starts_with($retour, $requete->getSchemeAndHttpHost() . '/')) {
            $retour = str_starts_with($requete->getPathInfo(), '/admin') ? '/admin' : '/';
        }

        return new RedirectResponse($retour);
    }
}
