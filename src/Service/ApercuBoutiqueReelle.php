<?php

namespace App\Service;

use App\Security\AdminPrincipal;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * « Aperçu boutique réelle » : l'administrateur principal voit le site comme en mode réel (sans bandeau ni textes de
 * démonstration), lui seul. Rien d'autre ne change : paiement Stripe en test, remise à neuf nocturne, non-indexation,
 * comptes de démonstration, garde de la démo... tout lit toujours IdentiteBoutique::modeDemo().
 *
 * Le choix est gardé dans la SESSION de l'administrateur principal (jamais en base, jamais dans un cookie que l'on
 * pourrait poser à la main) et revérifié à chaque requête : si l'utilisateur connecté n'est plus l'administrateur
 * principal, l'aperçu est ignoré et oublié. La déconnexion détruit la session : l'aperçu s'arrête.
 */
final class ApercuBoutiqueReelle
{
    public const CLE_SESSION = 'mise_en_service.apercu_reel';

    public function __construct(
        private RequestStack $requetes,
        private Security $securite,
        private AdminPrincipal $adminPrincipal,
    ) {
    }

    public function actif(): bool
    {
        $session = $this->sessionExistante();
        if (null === $session || true !== $session->get(self::CLE_SESSION)) {
            return false;
        }
        if (!$this->adminPrincipal->estAdminPrincipal($this->securite->getUser())) {
            $session->remove(self::CLE_SESSION);

            return false;
        }

        return true;
    }

    /** Démarre l'aperçu : seulement pour l'administrateur principal. */
    public function demarrer(): bool
    {
        if (!$this->adminPrincipal->estAdminPrincipal($this->securite->getUser())) {
            return false;
        }
        $this->requetes->getSession()->set(self::CLE_SESSION, true);

        return true;
    }

    public function arreter(): void
    {
        $this->sessionExistante()?->remove(self::CLE_SESSION);
    }

    /** Session déjà ouverte (jamais créée ici : un visiteur anonyme ne reçoit pas de cookie de session pour rien). */
    private function sessionExistante(): ?SessionInterface
    {
        $requete = $this->requetes->getMainRequest();
        if (null === $requete || !$requete->hasSession()) {
            return null;
        }
        $session = $requete->getSession();

        return $session->isStarted() || $requete->hasPreviousSession() ? $session : null;
    }
}
