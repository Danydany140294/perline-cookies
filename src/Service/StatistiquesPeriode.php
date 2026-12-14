<?php

namespace App\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Statistiques de vente sur une période choisie dans le tableau de bord : nombre de commandes, chiffre d'affaires,
 * panier moyen, articles les plus vendus.
 *
 * Mêmes définitions que StatistiquesAdmin (chiffres cohérents d'un bloc à l'autre) :
 * - commande comptée = statut « payé » (StatistiquesAdmin::STATUTS_PAYES), datée par son PAIEMENT (émission de la facture) ;
 *   les annulées, remboursées en totalité, en attente et « à vérifier » ne comptent pas ;
 * - chiffre d'affaires TTC = total payé (livraison comprise) diminué des remboursements partiels ; HT au prorata ;
 * - panier moyen = chiffre d'affaires TTC / nombre de commandes (0 sans commande) ;
 * - articles les plus vendus = quantités des lignes de ces commandes (un cookie seul et une box sont deux articles
 *   distincts ; toutes les box personnalisées comptent ensemble), chiffre d'affaires TTC des lignes avant remboursement.
 * Bornes : du premier jour 00:00 au dernier jour 23:59:59 inclus (heure du serveur).
 */
class StatistiquesPeriode
{
    public const DUREE_MAX_JOURS = 731; // deux ans : au-delà, la requête est refusée (évite un calcul démesuré par erreur de saisie)

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @return array{du: \DateTimeImmutable, au: \DateTimeImmutable, commandes: int, ca_ttc: float, ca_ht: float, panier_moyen: float, sans_ht: int, articles: list<array{nom: string, quantite: int, ca_ttc: float}>}
     */
    public function calculer(\DateTimeImmutable $du, \DateTimeImmutable $au, int $nombreArticles = 5): array
    {
        [$du, $au] = self::bornes($du, $au);
        $connexion = $this->em->getConnection();

        $commandes = $connexion->fetchAllAssociative(
            'SELECT c.id, c.total_ttc, c.total_ht, c.montant_rembourse FROM commande c
              WHERE c.statut IN (:statuts)
                AND c.id IN (SELECT f.commande_id FROM facture f WHERE f.type = :type AND f.date_emission >= :du AND f.date_emission < :fin)',
            ['statuts' => StatistiquesAdmin::STATUTS_PAYES, 'type' => 'facture', 'du' => $du->format('Y-m-d H:i:s'), 'fin' => $au->modify('+1 day')->format('Y-m-d H:i:s')],
            ['statuts' => ArrayParameterType::STRING]
        );

        $lignes = [] === $commandes ? [] : $connexion->fetchAllAssociative(
            'SELECT l.produit_id, l.box_id, COALESCE(p.name, b.nom, :inconnu) AS nom, SUM(l.quantite) AS quantite, SUM(l.quantite * l.prix_unitaire) AS ca_ttc
               FROM ligne_commande l
               LEFT JOIN produit p ON p.id = l.produit_id
               LEFT JOIN box b ON b.id = l.box_id
              WHERE l.commande_id IN (:ids)
              GROUP BY l.produit_id, l.box_id, nom',
            ['inconnu' => 'Article supprimé', 'ids' => array_map(static fn (array $c): int => (int) $c['id'], $commandes)],
            ['ids' => ArrayParameterType::INTEGER]
        );

        return ['du' => $du, 'au' => $au] + self::agreger($commandes, $lignes, $nombreArticles);
    }

    /**
     * Période valide : dates remises à minuit, dans l'ordre, au plus DUREE_MAX_JOURS jours.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public static function bornes(\DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $du = $du->setTime(0, 0);
        $au = $au->setTime(0, 0);
        if ($au < $du) {
            [$du, $au] = [$au, $du];
        }
        if ((int) $du->diff($au)->days >= self::DUREE_MAX_JOURS) {
            $du = $au->modify('-'.(self::DUREE_MAX_JOURS - 1).' days');
        }

        return [$du, $au];
    }

    /**
     * Calcul pur (testé sans base).
     *
     * @param list<array{id: mixed, total_ttc: mixed, total_ht: mixed, montant_rembourse: mixed}>       $commandes
     * @param list<array{produit_id: mixed, box_id: mixed, nom: mixed, quantite: mixed, ca_ttc: mixed}> $lignes
     *
     * @return array{commandes: int, ca_ttc: float, ca_ht: float, panier_moyen: float, sans_ht: int, articles: list<array{nom: string, quantite: int, ca_ttc: float}>}
     */
    public static function agreger(array $commandes, array $lignes, int $nombreArticles = 5): array
    {
        $ttcCentimes = 0;
        $ht = 0.0;
        $sansHt = 0;
        foreach ($commandes as $c) {
            $total = (float) $c['total_ttc'];
            $net = max(0.0, $total - (float) ($c['montant_rembourse'] ?? 0));
            $ttcCentimes += (int) round($net * 100);
            if (null === $c['total_ht']) {
                ++$sansHt;
            } elseif ($total > 0) {
                $ht += (float) $c['total_ht'] * $net / $total;
            }
        }
        $nombre = \count($commandes);

        $articles = [];
        foreach ($lignes as $l) {
            // Toutes les box personnalisées (même box modèle, tailles différentes) sont regroupées par le GROUP BY
            $articles[] = ['nom' => (string) $l['nom'], 'quantite' => (int) $l['quantite'], 'ca_ttc' => round((float) $l['ca_ttc'], 2)];
        }
        usort($articles, static fn (array $a, array $b): int => [$b['quantite'], $b['ca_ttc'], $a['nom']] <=> [$a['quantite'], $a['ca_ttc'], $b['nom']]);

        return [
            'commandes' => $nombre,
            'ca_ttc' => $ttcCentimes / 100,
            'ca_ht' => round($ht, 2),
            'panier_moyen' => $nombre > 0 ? round($ttcCentimes / $nombre / 100, 2) : 0.0,
            'sans_ht' => $sansHt,
            'articles' => \array_slice($articles, 0, max(0, $nombreArticles)),
        ];
    }
}
