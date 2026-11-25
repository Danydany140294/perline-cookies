<?php

namespace App\Tests\Entity;

use App\Entity\Produit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Lot 4, avec la base de test : la fiche détaillée est enregistrée telle quelle, et vide (NULL) tant qu'on n'y touche pas. */
class ProduitFicheBaseTest extends KernelTestCase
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
        $this->em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name LIKE :n')->setParameter('n', 'F-%')->execute();
        parent::tearDown();
    }

    private function nouveau(string $nom): Produit
    {
        $p = (new Produit())->setName($nom)->setPrix(3.5)->setDescription('Essai')->setStock(5)->setImage('essai.png');
        $this->em->persist($p);
        $this->em->flush();

        return $p;
    }

    public function testUnProduitSansFicheResteVideEnBase(): void
    {
        $id = $this->nouveau('F-vide')->getId();
        $this->em->clear();
        $p = $this->em->find(Produit::class, $id);

        $this->assertNull($p->getIngredients());
        $this->assertNull($p->getPoidsGrammes());
        $this->assertNull($p->getConservation());
        $this->assertNull($p->getConseils());
        $this->assertFalse($p->aUneFicheDetaillee());
    }

    public function testLaFicheRenseigneeEstRelueTelleQuelleEtVideeRevientANull(): void
    {
        $id = $this->nouveau('F-complet')->setIngredients('Farine')->setPoidsGrammes(85)->setConservation('5 jours')->setConseils('Tiède')->getId();
        $this->em->flush();
        $this->em->clear();
        $p = $this->em->find(Produit::class, $id);
        $this->assertSame([ 'Farine', 85, '5 jours', 'Tiède'], [$p->getIngredients(), $p->getPoidsGrammes(), $p->getConservation(), $p->getConseils()]);

        $p->setIngredients('  ')->setPoidsGrammes(null)->setConservation('')->setConseils(null);
        $this->em->flush();
        $this->em->clear();
        $p = $this->em->find(Produit::class, $id);
        $this->assertFalse($p->aUneFicheDetaillee());
    }
}
