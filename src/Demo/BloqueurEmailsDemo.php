<?php

namespace App\Demo;

use App\Service\IdentiteBoutique;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;

/**
 * Les adresses de la démonstration sont fictives, mais exemple.fr est un vrai domaine : aucun e-mail ne doit y partir.
 *
 * - Pendant l'installation de la démonstration, AUCUN e-mail ne part (confirmations, expéditions, alertes de stock...).
 * - Ensuite, en mode démonstration, un e-mail dont tous les destinataires sont fictifs (@exemple.fr ou compte de
 *   démonstration) est rejeté : par exemple quand l'administrateur « démo » fait passer une commande à « Expédiée ».
 *   Les e-mails vers de vraies adresses (alertes de la boutique, visiteurs inscrits) partent normalement.
 */
#[AsEventListener]
class BloqueurEmailsDemo
{
    public const DOMAINE_FICTIF = 'exemple.fr';

    private bool $actif = false;
    private int $bloques = 0;

    public function __construct(private IdentiteBoutique $boutique, private ComptesDemo $comptes)
    {
    }

    public function activer(): void
    {
        $this->actif = true;
        $this->bloques = 0;
    }

    public function desactiver(): int
    {
        $this->actif = false;

        return $this->bloques;
    }

    public function __invoke(MessageEvent $evenement): void
    {
        if ($this->actif) {
            $evenement->reject();
            ++$this->bloques;

            return;
        }
        if ($this->boutique->modeDemo() && $this->destinatairesFictifs($evenement)) {
            $evenement->reject();
        }
    }

    private function destinatairesFictifs(MessageEvent $evenement): bool
    {
        $adresses = array_map(static fn ($a): string => strtolower($a->getAddress()), $evenement->getEnvelope()->getRecipients());
        foreach ($adresses as $adresse) {
            if (!str_ends_with($adresse, '@' . self::DOMAINE_FICTIF) && !$this->comptes->estCompteDemo($adresse)) {
                return false;
            }
        }

        return $adresses !== [];
    }
}
