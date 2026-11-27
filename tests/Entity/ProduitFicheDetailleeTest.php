<?php

namespace App\Tests\Entity;

use App\Entity\Produit;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** Lot 4 : fiche détaillée du produit (ingrédients, poids, conservation, conseils) : tout est facultatif, vide = « information à venir ». */
class ProduitFicheDetailleeTest extends TestCase
{
    public function testParDefautRienNEstRenseigne(): void
    {
        $p = new Produit();

        $this->assertNull($p->getIngredients());
        $this->assertNull($p->getPoidsGrammes());
        $this->assertNull($p->getConservation());
        $this->assertNull($p->getConseils());
        $this->assertFalse($p->aUneFicheDetaillee(), 'Aucune donnée inventée : la fiche est vide au départ.');
    }

    public function testUnTexteVideOuFaitDEspacesRedevientNull(): void
    {
        $p = (new Produit())->setIngredients("  \n ")->setConservation('')->setConseils('   ');

        $this->assertNull($p->getIngredients());
        $this->assertNull($p->getConservation());
        $this->assertNull($p->getConseils());
        $this->assertFalse($p->aUneFicheDetaillee());
    }

    public function testLesValeursSaisiesSontConserveesSansEspacesAutour(): void
    {
        $p = (new Produit())->setIngredients(' Farine, beurre ')->setPoidsGrammes(85)->setConservation(' 5 jours ')->setConseils('À tiédir.');

        $this->assertSame('Farine, beurre', $p->getIngredients());
        $this->assertSame(85, $p->getPoidsGrammes());
        $this->assertSame('5 jours', $p->getConservation());
        $this->assertTrue($p->aUneFicheDetaillee());
    }

    public function testUneSeuleInformationSuffitPourEtreConsidereeRenseignee(): void
    {
        $this->assertTrue((new Produit())->setPoidsGrammes(60)->aUneFicheDetaillee());
        $this->assertTrue((new Produit())->setConseils('Tiède.')->aUneFicheDetaillee());
    }

    public function testLePoidsEtLaConservationSontBornes(): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $erreurs = fn (Produit $p): array => array_map(fn ($v): string => $v->getPropertyPath(), iterator_to_array($validateur->validate($p)));

        $this->assertContains('poidsGrammes', $erreurs((new Produit())->setPoidsGrammes(0)));
        $this->assertContains('poidsGrammes', $erreurs((new Produit())->setPoidsGrammes(5001)));
        $this->assertNotContains('poidsGrammes', $erreurs((new Produit())->setPoidsGrammes(85)));
        $this->assertContains('conservation', $erreurs((new Produit())->setConservation(str_repeat('x', 256))));
        $this->assertNotContains('conservation', $erreurs((new Produit())->setConservation(str_repeat('x', 255))));
    }
}
