<?php

namespace App\Tests\Support;

use App\Service\StripeCheckout;

/** Remplace StripeCheckout dans les tests (config/services.yaml, when@test) : aucun appel à Stripe, paramètres mémorisés. */
class FauxStripeCheckout extends StripeCheckout
{
    /** @var list<array<string, mixed>> paramètres des sessions créées pendant le test */
    public static array $sessions = [];

    public function creer(array $parametres): object
    {
        self::$sessions[] = $parametres;
        $id = 'cs_test_faux_' . bin2hex(random_bytes(8));

        return (object) ['id' => $id, 'url' => 'https://checkout.stripe.test/c/pay/' . $id];
    }
}
