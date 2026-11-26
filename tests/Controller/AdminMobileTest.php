<?php

namespace App\Tests\Controller;

use App\Controller\Admin\AdminMobileController;
use App\Enum\CommandeStatut;
use PHPUnit\Framework\TestCase;

/** Lot 12 : seules les étapes courantes et sans risque sont proposées d'un geste (le parcours complet est testé en E2E). */
class AdminMobileTest extends TestCase
{
    public function testLesEtapesRapidesExcluentTousLesStatutsARisque(): void
    {
        foreach ([CommandeStatut::ANNULEE, CommandeStatut::REMBOURSEE, CommandeStatut::RETOURNEE, CommandeStatut::A_VERIFIER, CommandeStatut::PAYEE, CommandeStatut::EN_ATTENTE] as $risque) {
            $this->assertNotContains($risque, AdminMobileController::ETAPES_RAPIDES, $risque->getLibelle());
        }
        // Livraison : Expédiée / Livrée ; retrait : Prête à retirer / Retirée (le mode de la commande filtre ce qui est proposé)
        $this->assertSame([CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::EXPEDIEE, CommandeStatut::LIVREE, CommandeStatut::PRETE_A_RETIRER, CommandeStatut::RETIREE], AdminMobileController::ETAPES_RAPIDES);
    }

    public function testLesAjustementsDeStockSontPetitsEtBornes(): void
    {
        $this->assertSame([-5, -1, 1, 5], AdminMobileController::PAS_STOCK);
        $this->assertNotContains(0, AdminMobileController::PAS_STOCK);
    }
}
