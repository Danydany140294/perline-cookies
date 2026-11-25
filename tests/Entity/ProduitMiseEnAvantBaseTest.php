<?php

namespace App\Tests\Entity;

use App\Entity\Produit;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Lot 14, avec la base de test : le carrousel ne retient que les cookies actifs cochés, dans l'ordre saisi. */
class ProduitMiseEnAvantBaseTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name LIKE :n')->setParameter('n', 'U-%')->execute();
        parent::tearDown();
    }

    private function produit(string $nom, bool $une, ?int $ordre, bool $actif = true): void
    {
        $p = (new Produit())->setName($nom)->setPrix(3.5)->setDescription('Essai')->setStock(10)->setImage('essai.png')->setIsActive($actif)->setMisEnAvant($une)->setOrdreMiseEnAvant($ordre);
        $this->em->persist($p);
        $this->em->flush();
    }

    /** @return list<string> */
    private function noms(?int $limite = null): array
    {
        $this->em->clear();

        return array_values(array_filter(
            array_map(static fn (Produit $p): string => $p->getName(), static::getContainer()->get(ProduitRepository::class)->findMisEnAvant($limite)),
            static fn (string $n): bool => str_starts_with($n, 'U-'),
        ));
    }

    public function testSeulsLesCookiesActifsEtCochesSortentDansLOrdre(): void
    {
        $this->produit('U-sans-ordre-b', true, null);
        $this->produit('U-sans-ordre-a', true, null);
        $this->produit('U-ordre-5', true, 5);
        $this->produit('U-ordre-1', true, 1);
        $this->produit('U-non-coche', false, 0);
        $this->produit('U-inactif', true, 0, false);

        $this->assertSame(['U-ordre-1', 'U-ordre-5', 'U-sans-ordre-a', 'U-sans-ordre-b'], $this->noms());
    }

    public function testLaLimiteEstRespectee(): void
    {
        $this->produit('U-a', true, 1);
        $this->produit('U-b', true, 2);

        $this->em->clear();
        $this->assertLessThanOrEqual(1, \count(static::getContainer()->get(ProduitRepository::class)->findMisEnAvant(1)));
    }
}
