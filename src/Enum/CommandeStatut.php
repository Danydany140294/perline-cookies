<?php

namespace App\Enum;

enum CommandeStatut: string
{
    case EN_ATTENTE = 'en_attente';
    case PAYEE = 'payee';
    case CONFIRMEE = 'confirmee';
    case EN_PREPARATION = 'en_preparation';
    case EXPEDIEE = 'expediee';
    case LIVREE = 'livree';
    /** Retrait sur place uniquement : la commande attend le client. */
    case PRETE_A_RETIRER = 'prete_a_retirer';
    /** Retrait sur place uniquement : le client est venu la chercher. */
    case RETIREE = 'retiree';
    case ANNULEE = 'annulee';
    /** Paiement reçu mais écart (montant, devise...) à contrôler à la main : jamais supprimable */
    case A_VERIFIER = 'a_verifier';
    /** Remboursée entièrement (le remboursement se fait dans le tableau de bord Stripe ; le webhook charge.refunded met à jour) */
    case REMBOURSEE = 'remboursee';
    /** Colis revenu au vendeur (échec de livraison) : l'administrateur décide ensuite du remboursement ou de la réexpédition. */
    case RETOURNEE = 'retournee';

    /** Certains statuts n'ont de sens que pour une livraison, d'autres que pour un retrait sur place. */
    public function convientAuMode(ModeLivraison $mode): bool
    {
        return match ($this) {
            self::EXPEDIEE, self::LIVREE, self::RETOURNEE => ModeLivraison::LIVRAISON === $mode,
            self::PRETE_A_RETIRER, self::RETIREE => ModeLivraison::RETRAIT === $mode,
            default => true,
        };
    }

    public function getLibelle(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente',
            self::PAYEE => 'Payée',
            self::CONFIRMEE => 'Confirmée',
            self::EN_PREPARATION => 'En préparation',
            self::EXPEDIEE => 'Expédiée',
            self::LIVREE => 'Livrée',
            self::PRETE_A_RETIRER => 'Prête à retirer',
            self::RETIREE => 'Retirée',
            self::ANNULEE => 'Annulée',
            self::A_VERIFIER => 'À vérifier',
            self::REMBOURSEE => 'Remboursée',
            self::RETOURNEE => 'Retournée',
        };
    }

    public function getBadgeClass(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'badge-warning',
            self::PAYEE => 'badge-success',
            self::CONFIRMEE => 'badge-info',
            self::EN_PREPARATION => 'badge-primary',
            self::EXPEDIEE => 'badge-secondary',
            self::LIVREE => 'badge-success',
            self::PRETE_A_RETIRER => 'badge-info',
            self::RETIREE => 'badge-success',
            self::ANNULEE => 'badge-danger',
            self::A_VERIFIER => 'badge-danger',
            self::REMBOURSEE => 'badge-secondary',
            self::RETOURNEE => 'badge-warning',
        };
    }
}
