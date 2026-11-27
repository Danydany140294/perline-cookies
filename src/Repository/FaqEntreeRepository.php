<?php

namespace App\Repository;

use App\Entity\FaqEntree;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FaqEntree>
 */
class FaqEntreeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FaqEntree::class);
    }

    /**
     * Entrées PUBLIÉES, regroupées par rubrique dans l'ordre de FaqEntree::RUBRIQUES, puis par « ordre » et par numéro.
     * Les rubriques sans entrée publiée n'apparaissent pas. Tableau vide = la page affiche « La FAQ arrive bientôt ».
     *
     * @return array<string, list<FaqEntree>> rubrique => entrées
     */
    public function publieesParRubrique(): array
    {
        $entrees = $this->createQueryBuilder('f')
            ->where('f.publiee = true')
            ->orderBy('f.ordre', 'ASC')
            ->addOrderBy('f.id', 'ASC')
            ->getQuery()->getResult();

        return self::grouper($entrees);
    }

    /**
     * @param iterable<FaqEntree> $entrees
     *
     * @return array<string, list<FaqEntree>>
     */
    public static function grouper(iterable $entrees): array
    {
        $parRubrique = [];
        foreach ($entrees as $entree) {
            $parRubrique[$entree->getRubrique()][] = $entree;
        }
        $trie = [];
        foreach (array_keys(FaqEntree::RUBRIQUES) as $cle) {
            if (isset($parRubrique[$cle])) {
                $trie[$cle] = $parRubrique[$cle];
            }
        }

        return $trie;
    }
}
