<?php

namespace App\Tests\Entity;

use App\Entity\Produit;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Lot 5, avec la base de test : un produit hors de sa période de vente n'est pas affiché ; les bornes sont incluses. */
class ProduitPeriodeBaseTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    /** @var list<Produit> */
    private array $crees = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name LIKE :n')->setParameter('n', 'P-%')->execute();
        parent::tearDown();
    }

    private function produit(string $nom, ?string $du, ?string $jusquAu): Produit
    {
        $p = (new Produit())->setName($nom)->setPrix(3.5)->setDescription('Essai')->setStock(10)->setImage('essai.png')->setIsActive(true);
        $p->setDisponibleDu($du ? new \DateTime($du) : null)->setDisponibleJusquAu($jusquAu ? new \DateTime($jusquAu) : null);
        $this->em->persist($p);
        $this->em->flush();

        return $this->crees[] = $p;
    }

    /** @return list<string> */
    private function noms(): array
    {
        $this->em->clear();

        return array_map(fn (Produit $p): string => $p->getName(), static::getContainer()->get(ProduitRepository::class)->findAffichables());
    }

    public function testLesBornesSontIncluesEtHorsPeriodeEstMasque(): void
    {
        $this->produit('P-sans-dates', null, null);
        $this->produit('P-fini-hier', null, 'yesterday');
        $this->produit('P-commence-demain', 'tomorrow', null);
        $this->produit('P-fini-aujourdhui', null, 'today');
        $this->produit('P-commence-aujourdhui', 'today', null);

        $noms = $this->noms();

        $this->assertContains('P-sans-dates', $noms);
        $this->assertContains('P-fini-aujourdhui', $noms);
        $this->assertContains('P-commence-aujourdhui', $noms);
        $this->assertNotContains('P-fini-hier', $noms);
        $this->assertNotContains('P-commence-demain', $noms);
    }

    public function testLesNouveautesNeSontListeesQueSiLaDateNEstPasEchue(): void
    {
        $a = $this->produit('P-nouveau', null, null)->setNouveauteJusquAu(new \DateTime('tomorrow'));
        $b = $this->produit('P-ancien', null, null)->setNouveauteJusquAu(new \DateTime('yesterday'));
        $this->em->flush();
        $this->em->clear();

        $noms = array_map(fn (Produit $p): string => $p->getName(), static::getContainer()->get(ProduitRepository::class)->findNouveautes());

        $this->assertContains('P-nouveau', $noms);
        $this->assertNotContains('P-ancien', $noms);
        $this->assertNotNull($a->getId());
        $this->assertNotNull($b->getId());
    }
}
