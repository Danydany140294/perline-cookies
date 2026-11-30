<?php

namespace App\Tests\Controller;

use App\Controller\PaiementController;
use App\Enum\CommandeStatut;
use PHPUnit\Framework\TestCase;

/** Page de confirmation : « paiement reçu » seulement quand Stripe l'a confirmé ; échec réel = annulée. */
class EtatPaiementTest extends TestCase
{
    public function testEtatMontreAuClient(): void
    {
        $this->assertSame('attente', PaiementController::etatPaiement(CommandeStatut::EN_ATTENTE));
        $this->assertSame('attente', PaiementController::etatPaiement(CommandeStatut::A_VERIFIER)); // jamais « reçu » sur un écart
        $this->assertSame('attente', PaiementController::etatPaiement(null));
        $this->assertSame('echec', PaiementController::etatPaiement(CommandeStatut::ANNULEE));
        foreach ([CommandeStatut::PAYEE, CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::EXPEDIEE, CommandeStatut::LIVREE] as $s) {
            $this->assertSame('payee', PaiementController::etatPaiement($s), $s->value);
        }
    }
}
