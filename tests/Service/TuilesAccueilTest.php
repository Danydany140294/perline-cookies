<?php

namespace App\Tests\Service;

use App\Entity\Produit;
use App\Entity\TuileAccueil;
use App\Service\TuilesAccueil;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** Tuiles de l'accueil. Sans personnalisation, les valeurs par défaut ; les champs vides n'écrasent rien. */
class TuilesAccueilTest extends TestCase
{
    private function produit(string $nom, int $stock = 10): Produit
    {
        return (new Produit())->setName($nom)->setStock($stock)->setIsActive(true);
    }

    private function par(array $tuiles, string $role): array
    {
        foreach ($tuiles as $t) {
            if ($t['role'] === $role) {
                return $t;
            }
        }
        $this->fail('Tuile absente : '.$role);
    }

    public function testSansAucunePersonnalisationLaMosaiqueEstCelleParDefaut(): void
    {
        $tuiles = TuilesAccueil::resoudre([], $this->produit('Pistache'), false);

        $this->assertSame(['titre', 'vedette', 'boxes', 'saveurs', 'artisan', 'info'], array_column($tuiles, 'role'), 'Six tuiles (maquette) : « livraison » masquée par défaut, « nouveauté » absente sans vraie nouveauté.');
        $this->assertSame('Cookies d\'exception', $this->par($tuiles, 'titre')['titre']);
        $this->assertSame('Pistache', $this->par($tuiles, 'vedette')['produit']->getName());
        $this->assertNull($this->par($tuiles, 'artisan')['image'], 'Aucune photo inventée.');
    }

    public function testLaTuileNouveauteNeParaitQuAvecUneVraieNouveaute(): void
    {
        $this->assertContains('nouveaute', array_column(TuilesAccueil::resoudre([], null, true), 'role'));
        $this->assertNotContains('nouveaute', array_column(TuilesAccueil::resoudre([], null, false), 'role'));
    }

    public function testUneSaisiePartielleNeRemplaceQueLesChampsRenseignes(): void
    {
        $perso = (new TuileAccueil())->setRole('boxes')->setTitre('Nos coffrets')->setImage('boite.jpg')->setImageAlt('Une boîte ouverte')->setPointX(30)->setPointY(70);
        $tuile = $this->par(TuilesAccueil::resoudre(['boxes' => $perso], null, false), 'boxes');

        $this->assertSame('Nos coffrets', $tuile['titre']);
        $this->assertSame('boxes', $tuile['lien'], 'Lien vide : celui du rôle.');
        $this->assertSame('boite.jpg', $tuile['image']);
        $this->assertSame([30, 70], [$tuile['pointX'], $tuile['pointY']]);
    }

    public function testUneTuileMasqueeDisparaitMaisLaTuileTitreNePeutPasLEtre(): void
    {
        $masquees = ['livraison' => (new TuileAccueil())->setRole('livraison')->setActive(false), 'titre' => (new TuileAccueil())->setRole('titre')->setActive(false)];
        $roles = array_column(TuilesAccueil::resoudre($masquees, null, false), 'role');

        $this->assertNotContains('livraison', $roles);
        $this->assertContains('titre', $roles, 'La grande tuile titre porte le seul h1 de la page.');
    }

    public function testLaTuileLivraisonMasqueeParDefautRevientQuandLAdministrationLAffiche(): void
    {
        $affichee = ['livraison' => (new TuileAccueil())->setRole('livraison')->setActive(true)];

        $this->assertNotContains('livraison', array_column(TuilesAccueil::resoudre([], null, false), 'role'));
        $this->assertContains('livraison', array_column(TuilesAccueil::resoudre($affichee, null, false), 'role'));
    }

    public function testLOrdreSaisiChangeLaPosition(): void
    {
        $perso = ['info' => (new TuileAccueil())->setRole('info')->setOrdre(1)];
        $roles = array_column(TuilesAccueil::resoudre($perso, null, false), 'role');

        $this->assertSame('info', $roles[0]);
    }

    public function testLeCookieVedetteChoisiEnRuptureEstRemplaceParLeRepli(): void
    {
        $rupture = $this->produit('Choisi mais épuisé', 0);
        $perso = ['vedette' => (new TuileAccueil())->setRole('vedette')->setProduit($rupture)];
        $tuile = $this->par(TuilesAccueil::resoudre($perso, $this->produit('Repli'), false), 'vedette');

        $this->assertSame('Repli', $tuile['produit']->getName());
        $dispo = $this->produit('Choisi disponible');
        $this->assertSame('Choisi disponible', $this->par(TuilesAccueil::resoudre(['vedette' => (new TuileAccueil())->setRole('vedette')->setProduit($dispo)], $this->produit('Repli'), false), 'vedette')['produit']->getName());
    }

    public function testValidationTexteAlternatifVideoEtPointCentral(): void
    {
        // L'unicité du rôle (UniqueEntity) demande la base : elle est testée en E2E ; ici on neutralise ce seul validateur.
        $fabrique = new class extends \Symfony\Component\Validator\ConstraintValidatorFactory {
            public function getInstance(\Symfony\Component\Validator\Constraint $contrainte): \Symfony\Component\Validator\ConstraintValidatorInterface
            {
                if ($contrainte instanceof \Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity) {
                    return new class extends \Symfony\Component\Validator\ConstraintValidator {
                        public function validate(mixed $value, \Symfony\Component\Validator\Constraint $constraint): void
                        {
                        }
                    };
                }

                return parent::getInstance($contrainte);
            }
        };
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->setConstraintValidatorFactory($fabrique)->getValidator();
        $chemins = fn (TuileAccueil $t): array => array_map(fn ($v): string => $v->getPropertyPath(), iterator_to_array($validateur->validate($t)));

        $this->assertSame([], $chemins((new TuileAccueil())->setRole('artisan')));
        $this->assertContains('imageAlt', $chemins((new TuileAccueil())->setRole('artisan')->setImage('a.jpg')));
        $this->assertSame([], $chemins((new TuileAccueil())->setRole('artisan')->setImage('a.jpg')->setImageAlt('En cuisine')));
        $this->assertContains('image', $chemins((new TuileAccueil())->setRole('artisan')->setVideo('v.mp4')), 'Une vidéo exige une image fixe.');
        $this->assertContains('pointX', $chemins((new TuileAccueil())->setRole('artisan')->setPointX(120)));
        $this->assertContains('produit', $chemins((new TuileAccueil())->setRole('boxes')->setProduit($this->produit('X'))), 'Un cookie ne se choisit que pour la vedette.');
        $this->assertContains('role', $chemins((new TuileAccueil())->setRole('inconnu')));
    }
}
