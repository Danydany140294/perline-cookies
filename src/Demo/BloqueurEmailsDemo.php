<?php

namespace App\Demo;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;

/**
 * Pendant l'installation de la démonstration, AUCUN e-mail ne part (les adresses @exemple.fr sont fictives, mais
 * exemple.fr est un vrai domaine) : confirmations, expéditions, alertes de stock... sont rejetés à la source.
 */
#[AsEventListener]
class BloqueurEmailsDemo
{
    private bool $actif = false;
    private int $bloques = 0;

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
        }
    }
}
