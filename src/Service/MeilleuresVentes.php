<?php

namespace App\Service;

use App\Entity\LigneCommande;
use App\Entity\Produit;
use App\Enum\CommandeStatut;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Meilleures ventes (carrousel « mis en avant » de la page des cookies), calculées sur les VRAIES ventes uniquement :
 * quantités des lignes de commandes payées et non annulées / remboursées / retournées / à vérifier. Les cookies vendus
 * dans une box ne comptent pas. Si moins de SEUIL_MINIMUM cookies différents ont été vendus, la liste est vide
 * et le carrousel masque la rubrique (rien n'est inventé, pas de « meilleure vente » sur trois commandes).
 */
class MeilleuresVentes
{
    public const SEUIL_MINIMUM = 3;
    public const STATUTS_RETENUS = [
        CommandeStatut::PAYEE, CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::EXPEDIEE, CommandeStatut::LIVREE,
        CommandeStatut::PRETE_A_RETIRER, CommandeStatut::RETIREE, // retrait sur place
    ];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<Produit> cookies actifs, du plus vendu au moins vendu ; vide si les ventes réelles sont insuffisantes */
    public function liste(int $limite = 4): array
    {
        $lignes = $this->em->createQueryBuilder()
            ->select('IDENTITY(l.produit) AS produit_id', 'SUM(l.quantite) AS vendus')
            ->from(LigneCommande::class, 'l')
            ->join('l.commande', 'c')
            ->where('l.produit IS NOT NULL')
            ->andWhere('c.statut IN (:statuts)')
            ->setParameter('statuts', self::STATUTS_RETENUS)
            ->groupBy('l.produit')
            ->orderBy('vendus', 'DESC')
            ->addOrderBy('l.produit', 'ASC')
            ->getQuery()->getArrayResult();

        return self::retenir($lignes, $this->em->getRepository(Produit::class)->findBy(['isActive' => true]), $limite);
    }

    /**
     * @param list<array{produit_id: mixed, vendus: mixed}> $lignes triées par quantité décroissante
     * @param list<Produit>                                 $actifs
     *
     * @return list<Produit>
     */
    public static function retenir(array $lignes, array $actifs, int $limite): array
    {
        $parId = [];
        foreach ($actifs as $p) {
            $parId[$p->getId()] = $p;
        }
        $vendus = array_values(array_filter($lignes, static fn (array $l): bool => (int) $l['vendus'] > 0));
        if (\count($vendus) < self::SEUIL_MINIMUM) {
            return [];
        }
        $resultat = [];
        foreach ($vendus as $l) {
            if (isset($parId[(int) $l['produit_id']])) {
                $resultat[] = $parId[(int) $l['produit_id']];
            }
            if (\count($resultat) >= $limite) {
                break;
            }
        }

        return $resultat;
    }
}
