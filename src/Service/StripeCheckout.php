<?php

namespace App\Service;

/**
 * Création d'une session Stripe Checkout (appel réseau à Stripe, clé secrète STRIPE_SECRET_KEY).
 * Isolé ici pour pouvoir être remplacé dans les tests (config/services.yaml, when@test) : aucun appel réseau en PHPUnit.
 */
class StripeCheckout
{
    /**
     * @param array<string, mixed> $parametres
     *
     * @return object session créée : propriétés id (cs_…) et url (page de paiement hébergée par Stripe)
     */
    public function creer(array $parametres): object
    {
        \Stripe\Stripe::setApiKey($_ENV['STRIPE_SECRET_KEY'] ?? '');

        return \Stripe\Checkout\Session::create($parametres);
    }
}
