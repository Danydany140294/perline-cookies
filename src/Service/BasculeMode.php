<?php

namespace App\Service;

use App\Entity\JournalAdmin;
use Doctrine\DBAL\Connection;

/**
 * Bascule « Démonstration / Boutique réelle » de la page « Mise en service ». Le contrôleur vérifie l'accès (administrateur
 * principal), le jeton CSRF, la limite de tentatives et le mot de passe ; ce service revérifie le fond :
 * - vers la boutique réelle : tous les points de la liste de contrôle au vert ;
 * - vers la démonstration : s'il existe des commandes réelles, confirmation explicite obligatoire (la remise à neuf de la
 *   nuit effacerait les données de la boutique).
 *
 * Le mode est écrit dans les Paramètres (table parametre_boutique) ; BOUTIQUE_MODE_DEMO reste la valeur par défaut.
 * Chaque bascule est journalisée (qui, quand, adresse IP) et une alerte part à l'adresse des alertes. L'auteur est noté
 * « administrateur principal », jamais son adresse : le journal est lisible par les autres administrateurs.
 */
class BasculeMode
{
    public const AUTEUR = 'administrateur principal';

    public function __construct(
        private ParametresBoutique $parametres,
        private IdentiteBoutique $boutique,
        private ControleMiseEnService $controle,
        private JournalAdminService $journal,
        private AlertesAdmin $alertes,
        private Connection $connexion,
    ) {
    }

    /** Commandes réelles : payées (tout statut sauf « en attente »), passées depuis l'ouverture de la boutique réelle. */
    public function commandesReelles(): int
    {
        $depuis = (string) ($this->parametres->boutique()['mode_reel_depuis'] ?? '');
        if ('' === $depuis) {
            return $this->boutique->modeDemo() ? 0 : (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM commande WHERE statut <> 'en_attente'");
        }
        try {
            $date = new \DateTimeImmutable($depuis);
        } catch (\Exception) {
            return (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM commande WHERE statut <> 'en_attente'");
        }

        return (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM commande WHERE statut <> 'en_attente' AND date_commande >= :depuis", ['depuis' => $date->format('Y-m-d H:i:s')]);
    }

    /**
     * @return string|null message d'erreur, ou null si la bascule est faite
     */
    public function basculer(bool $versDemo, string $ip, bool $commandesConfirmees, ?\DateTimeImmutable $maintenant = null): ?string
    {
        $maintenant ??= new \DateTimeImmutable();
        $demoActuel = $this->boutique->modeDemo();
        if ($versDemo === $demoActuel) {
            return $versDemo ? 'La boutique est déjà en démonstration.' : 'La boutique est déjà en mode réel.';
        }
        $commandes = 0;
        if ($versDemo) {
            $commandes = $this->commandesReelles();
            if ($commandes > 0 && !$commandesConfirmees) {
                return sprintf('%d commande(s) réelle(s) existe(nt) : cochez la confirmation (la remise à neuf de la nuit effacerait ces données).', $commandes);
            }
        } elseif (!$this->controle->pret()) {
            return 'Passage refusé : un ou plusieurs points de la liste de contrôle ne sont pas prêts.';
        }

        $this->parametres->definirModeDemo($versDemo, $maintenant);

        $libelle = $versDemo ? 'Retour en démonstration' : 'Passage en boutique réelle';
        $this->journal->journaliser(self::AUTEUR, JournalAdmin::ACTION_MISE_EN_SERVICE, 'MiseEnService', null, $libelle,
            ['mode' => $versDemo ? 'boutique réelle' : 'démonstration'],
            ['mode' => $versDemo ? 'démonstration' : 'boutique réelle', 'ip' => $ip, 'commandes_reelles' => $commandes]);

        $this->alertes->miseEnService($libelle, sprintf(
            "%s, le %s, par l'%s (adresse IP : %s).\n\n%s\n\nSi vous n'êtes pas à l'origine de ce changement, changez immédiatement le mot de passe de l'administrateur principal.\n",
            $libelle,
            $maintenant->format('d/m/Y à H:i'),
            self::AUTEUR,
            $ip,
            $versDemo
                ? sprintf('Bandeau de démonstration, non-indexation et remise à neuf de la nuit réactivés.%s', $commandes > 0 ? sprintf(' %d commande(s) réelle(s) existaient : la confirmation a été donnée.', $commandes) : '')
                : 'Plus de bandeau ni de filigrane, indexation autorisée, comptes de démonstration désactivés, remise à neuf de la nuit refusée.'
        ));

        return null;
    }
}
