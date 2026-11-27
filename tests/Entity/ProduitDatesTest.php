<?php

namespace App\Tests\Entity;

use App\Entity\Produit;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** Lot 5 : nouveauté, édition limitée et disponibilité par dates (bornes incluses, fuseau Europe/Paris). */
class ProduitDatesTest extends TestCase
{
    private function paris(string $dateHeure): \DateTimeImmutable
    {
        return new \DateTimeImmutable($dateHeure, new \DateTimeZone('Europe/Paris'));
    }

    private function produit(): Produit
    {
        return (new Produit())->setStock(10)->setIsActive(true);
    }

    public function testParDefautRienNEstLimite(): void
    {
        $p = $this->produit();

        $this->assertFalse($p->isNouveaute(), 'Pas de nouveauté tant qu\'aucune date n\'est saisie.');
        $this->assertFalse($p->isEditionLimitee());
        $this->assertTrue($p->estDansLaPeriodeDeVente());
        $this->assertTrue($p->isDisponible());
    }

    public function testLaNouveauteDureJusquAuJourInclus(): void
    {
        $p = $this->produit()->setNouveauteJusquAu(new \DateTime('2026-12-24'));

        $this->assertTrue($p->isNouveaute($this->paris('2026-12-23 12:00')), 'la veille');
        $this->assertTrue($p->isNouveaute($this->paris('2026-12-24 00:00')), 'le jour même, dès minuit');
        $this->assertTrue($p->isNouveaute($this->paris('2026-12-24 23:59')), 'le jour même, jusqu\'à minuit');
        $this->assertFalse($p->isNouveaute($this->paris('2026-12-25 00:00')), 'le lendemain');
    }

    public function testLaPeriodeDeVenteAvecDebutEtFin(): void
    {
        $p = $this->produit()->setDisponibleDu(new \DateTime('2026-12-01'))->setDisponibleJusquAu(new \DateTime('2026-12-31'));

        $this->assertFalse($p->estDansLaPeriodeDeVente($this->paris('2026-11-30 23:59')), 'veille du début');
        $this->assertTrue($p->estDansLaPeriodeDeVente($this->paris('2026-12-01 00:00')), 'jour du début');
        $this->assertTrue($p->estDansLaPeriodeDeVente($this->paris('2026-12-31 23:59')), 'jour de la fin');
        $this->assertFalse($p->estDansLaPeriodeDeVente($this->paris('2027-01-01 00:00')), 'lendemain de la fin');
    }

    public function testUneDateVideSignifieSansLimite(): void
    {
        $this->assertTrue($this->produit()->setDisponibleDu(new \DateTime('2026-12-01'))->estDansLaPeriodeDeVente($this->paris('2030-01-01')), 'début seul : sans fin');
        $this->assertTrue($this->produit()->setDisponibleJusquAu(new \DateTime('2026-12-31'))->estDansLaPeriodeDeVente($this->paris('2020-01-01')), 'fin seule : déjà disponible');
    }

    public function testLeJourSeCalculeEnHeureDeParisPasEnUtc(): void
    {
        $p = $this->produit()->setDisponibleDu(new \DateTime('2026-07-01'));
        // 30 juin 22:30 UTC = 1er juillet 00:30 à Paris (heure d'été) : le produit est déjà vendable
        $this->assertTrue($p->estDansLaPeriodeDeVente(new \DateTimeImmutable('2026-06-30 22:30', new \DateTimeZone('UTC'))));
        $this->assertFalse($p->estDansLaPeriodeDeVente(new \DateTimeImmutable('2026-06-30 21:30', new \DateTimeZone('UTC'))));
    }

    public function testHorsPeriodeLeProduitNEstNiDisponibleNiAchetableMemeEnStock(): void
    {
        $p = $this->produit()->setDisponibleJusquAu(new \DateTime('yesterday'));

        $this->assertTrue($p->getStock() > 0);
        $this->assertFalse($p->isDisponible());
        $this->assertFalse($p->isAchetable());
        $this->assertSame('Hors période de vente', $p->getMessageDisponibilite());
    }

    public function testUneFinAvantLeDebutEstRefusee(): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $p = $this->produit()->setDisponibleDu(new \DateTime('2026-12-31'))->setDisponibleJusquAu(new \DateTime('2026-12-01'));
        $chemins = array_map(fn ($v): string => $v->getPropertyPath(), iterator_to_array($validateur->validate($p)));

        $this->assertContains('disponibleJusquAu', $chemins);
    }
}
