<?php

namespace App\Repository;

use App\Entity\Produit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Produit>
 */
class ProduitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Produit::class);
    }

    //    /**
    //     * @return Produit[] Returns an array of Produit objects
    //     */
        /**
     * Cookies vendables : actifs (réglage de l'administrateur) ET en stock. Même règle que Produit::isDisponible().
     *
     * @return list<Produit>
     */
    public function findDisponibles(array $ordre = ['name' => 'ASC'], ?int $limite = null): array
    {
        return $this->requete($ordre, $limite, true);
    }

    /**
     * Cookies AFFICHÉS au catalogue : tous les actifs, y compris ceux en rupture (badge « Indisponible » et achat
     * désactivé). Un cookie désactivé par l'administrateur n'est jamais affiché.
     *
     * @return list<Produit>
     */
    public function findAffichables(array $ordre = ['name' => 'ASC'], ?int $limite = null): array
    {
        return $this->requete($ordre, $limite, false);
    }

    /**
     * Cookies affichés dont la date de nouveauté n'est pas échue. Vide tant qu'aucune nouveauté n'est saisie
     * (le tri « Nouveautés » et la tuile « nouveauté » n'apparaissent alors pas).
     *
     * @return list<Produit>
     */
    public function findNouveautes(): array
    {
        return array_values(array_filter($this->findAffichables(['id' => 'ASC']), static fn (Produit $p): bool => $p->isNouveaute()));
    }

    /**
     * Cookies « mis à la une » (carrousel de la page des cookies) : affichés au catalogue, cochés « Mettre à la une »,
     * triés par ordre (ceux sans ordre en dernier, puis par nom). S'appuie sur findAffichables() : un cookie inactif ou
     * hors de sa période de vente n'est jamais proposé.
     *
     * @return list<Produit>
     */
    public function findMisEnAvant(?int $limite = null): array
    {
        $liste = array_values(array_filter($this->findAffichables(['name' => 'ASC']), static fn (Produit $p): bool => $p->isMisEnAvant()));
        usort($liste, static fn (Produit $a, Produit $b): int => [$a->getOrdreMiseEnAvant() ?? \PHP_INT_MAX, $a->getName()] <=> [$b->getOrdreMiseEnAvant() ?? \PHP_INT_MAX, $b->getName()]);

        return null === $limite ? $liste : \array_slice($liste, 0, $limite);
    }

    private function requete(array $ordre, ?int $limite, bool $enStockSeulement): array
    {
        $qb = $this->createQueryBuilder('p')->where('p.isActive = true')
            // Période de vente (lot 5) : un produit hors de ses dates n'est ni affiché ni vendu ; une date vide = pas de limite
            ->andWhere('p.disponibleDu IS NULL OR p.disponibleDu <= :jour')
            ->andWhere('p.disponibleJusquAu IS NULL OR p.disponibleJusquAu >= :jour')
            ->setParameter('jour', (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d'));
        if ($enStockSeulement) {
            $qb->andWhere('p.stock > 0');
        }
        foreach ($ordre as $champ => $sens) {
            $qb->addOrderBy('p.' . $champ, $sens);
        }
        if ($limite !== null) {
            $qb->setMaxResults($limite);
        }

        return $qb->getQuery()->getResult();
    }
//    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('p.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Produit
    //    {
    //        return $this->createQueryBuilder('p')
    //            ->andWhere('p.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
