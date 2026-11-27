<?php

namespace App\Tests\Service;

use App\Entity\Commande;
use App\Enum\CommandeStatut;
use App\Enum\ModeLivraison;
use App\Service\Facturation;
use App\Service\StatistiquesAdmin;
use App\Tests\Support\AvecWorkflow;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Retrait sur place : « Prête à retirer » puis « Retirée », jamais « Expédiée » ni « Livrée » ; en livraison, l'inverse. */
class StatutsRetraitTest extends KernelTestCase
{
    use AvecWorkflow;

    private function commande(CommandeStatut $statut, ModeLivraison $mode = ModeLivraison::RETRAIT): Commande
    {
        return (new Commande())->setStatut($statut)->setModeLivraison($mode);
    }

    public function testParcoursCompletDUnRetrait(): void
    {
        $service = $this->changementStatut();
        $commande = $this->commande(CommandeStatut::EN_PREPARATION);

        $service->appliquer($commande, CommandeStatut::PRETE_A_RETIRER, 'test');
        $service->appliquer($commande, CommandeStatut::RETIREE, 'test');

        $this->assertSame(CommandeStatut::RETIREE, $commande->getStatut());
        $this->assertFalse($commande->isEnCours());
    }

    /** @dataProvider interditsEnRetrait */
    public function testEnRetraitCesPassagesSontRefuses(CommandeStatut $de, CommandeStatut $vers): void
    {
        $service = $this->changementStatut();
        $commande = $this->commande($de);

        $this->assertFalse($service->peutAller($commande, $de, $vers));
        $this->expectException(\LogicException::class);
        $service->appliquer($commande, $vers, 'test');
    }

    public static function interditsEnRetrait(): iterable
    {
        yield 'expédier' => [CommandeStatut::EN_PREPARATION, CommandeStatut::EXPEDIEE];
        yield 'livrer' => [CommandeStatut::EN_PREPARATION, CommandeStatut::LIVREE];
        yield 'livrer une ancienne expédiée' => [CommandeStatut::EXPEDIEE, CommandeStatut::LIVREE];
        yield 'retour de colis' => [CommandeStatut::EXPEDIEE, CommandeStatut::RETOURNEE];
        yield 'retirée sans être prête' => [CommandeStatut::EN_PREPARATION, CommandeStatut::RETIREE];
        yield 'prête sans préparation' => [CommandeStatut::PAYEE, CommandeStatut::PRETE_A_RETIRER];
    }

    /** @dataProvider interditsEnLivraison */
    public function testEnLivraisonLesStatutsDeRetraitSontRefuses(CommandeStatut $de, CommandeStatut $vers): void
    {
        $service = $this->changementStatut();

        $this->assertFalse($service->peutAller($this->commande($de, ModeLivraison::LIVRAISON), $de, $vers));
    }

    public static function interditsEnLivraison(): iterable
    {
        yield 'prête à retirer' => [CommandeStatut::EN_PREPARATION, CommandeStatut::PRETE_A_RETIRER];
        yield 'rattrapage' => [CommandeStatut::EXPEDIEE, CommandeStatut::PRETE_A_RETIRER];
        yield 'retirée' => [CommandeStatut::PRETE_A_RETIRER, CommandeStatut::RETIREE];
    }

    public function testChoixProposesALAdministrateurSelonLeMode(): void
    {
        $service = $this->changementStatut();

        $retrait = $service->statutsChoisissablesParAdmin($this->commande(CommandeStatut::EN_PREPARATION));
        $livraison = $service->statutsChoisissablesParAdmin($this->commande(CommandeStatut::EN_PREPARATION, ModeLivraison::LIVRAISON));

        $this->assertContains(CommandeStatut::PRETE_A_RETIRER, $retrait);
        $this->assertNotContains(CommandeStatut::EXPEDIEE, $retrait);
        $this->assertNotContains(CommandeStatut::LIVREE, $retrait);
        $this->assertContains(CommandeStatut::EXPEDIEE, $livraison);
        $this->assertNotContains(CommandeStatut::PRETE_A_RETIRER, $livraison);
    }

    /** Une ancienne commande en retrait passée à « Expédiée » par erreur peut rejoindre le bon parcours. */
    public function testRattrapageDUneAncienneCommandeExpediee(): void
    {
        $service = $this->changementStatut();
        $commande = $this->commande(CommandeStatut::EXPEDIEE);

        $service->appliquer($commande, CommandeStatut::PRETE_A_RETIRER, 'test');

        $this->assertSame(CommandeStatut::PRETE_A_RETIRER, $commande->getStatut());
    }

    public function testAnnulationEtRemboursementRestentPossibles(): void
    {
        $service = $this->changementStatut();

        $this->assertTrue($service->peutAller($this->commande(CommandeStatut::PRETE_A_RETIRER), CommandeStatut::PRETE_A_RETIRER, CommandeStatut::ANNULEE));
        $this->assertTrue($service->peutAller($this->commande(CommandeStatut::PRETE_A_RETIRER), CommandeStatut::PRETE_A_RETIRER, CommandeStatut::REMBOURSEE));
        $this->assertTrue($service->peutAller($this->commande(CommandeStatut::RETIREE), CommandeStatut::RETIREE, CommandeStatut::REMBOURSEE));
        $this->assertNotNull($service->avertissementAnnulation(CommandeStatut::PRETE_A_RETIRER, CommandeStatut::ANNULEE));
    }

    public function testLesVentesEnRetraitComptentDansLeChiffreDAffaires(): void
    {
        $this->assertContains('prete_a_retirer', StatistiquesAdmin::STATUTS_PAYES);
        $this->assertContains('retiree', StatistiquesAdmin::STATUTS_PAYES);
    }

    public function testMessageAuClientSansAnnonceDeLivraison(): void
    {
        $this->assertSame('Votre commande est prête à retirer', $this->commande(CommandeStatut::PRETE_A_RETIRER)->getMessageLivraison());
        $this->assertStringContainsString('prête à retirer', $this->commande(CommandeStatut::EN_PREPARATION)->getMessageLivraison());
    }
}
