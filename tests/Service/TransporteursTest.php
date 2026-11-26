<?php

namespace App\Tests\Service;

use App\Service\FraisLivraisonService;
use App\Service\ParametresBoutique;
use PHPUnit\Framework\TestCase;

/** Le transporteur se choisit dans une liste (Paramètres), le transporteur par défaut en premier. */
class TransporteursTest extends TestCase
{
    public function testLeTransporteurParDefautEstEnTeteSansDoublon(): void
    {
        $service = new FraisLivraisonService(['transporteur' => 'Colissimo', 'transporteurs' => ['Chronopost', 'colissimo', ' ', 'Mondial Relay']] + FraisLivraisonService::CONFIG_PAR_DEFAUT);

        $this->assertSame(['Colissimo', 'Chronopost', 'Mondial Relay'], $service->transporteurs());
    }

    public function testSansListeSeulLeTransporteurParDefautEstPropose(): void
    {
        $this->assertSame(['Colissimo'], (new FraisLivraisonService())->transporteurs());
    }

    public function testLaListeEstUnParametreModifiable(): void
    {
        $this->assertSame(ParametresBoutique::TYPE_NOMS, ParametresBoutique::CHAMPS['livraison.transporteurs']['type']);
        $this->assertSame(['Colissimo', 'Chronopost'], ParametresBoutique::normaliser(ParametresBoutique::TYPE_NOMS, ' Colissimo, ,Chronopost '));
    }

    /** Aucun champ libre : la fiche commande de l'administration utilise une liste. */
    public function testLAdministrationNUtilisePasDeChampTexte(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../src/Controller/Admin/CommandeCrudController.php');

        $this->assertStringContainsString("ChoiceField::new('transporteur'", $source);
        $this->assertStringNotContainsString("TextField::new('transporteur'", $source);
    }
}
