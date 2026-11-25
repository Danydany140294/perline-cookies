<?php

namespace App\Repository;

use App\Entity\TuileAccueil;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TuileAccueil>
 */
class TuileAccueilRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TuileAccueil::class);
    }

    /** @return array<string, TuileAccueil> personnalisations existantes, indexées par rôle */
    public function parRole(): array
    {
        $parRole = [];
        foreach ($this->findBy([], ['ordre' => 'ASC', 'id' => 'ASC']) as $tuile) {
            $parRole[$tuile->getRole()] = $tuile;
        }

        return $parRole;
    }
}
