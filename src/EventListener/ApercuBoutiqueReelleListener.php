<?php

namespace App\EventListener;

use App\Service\ApercuBoutiqueReelle;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Pages vues en « Aperçu boutique réelle » : jamais gardées par un cache (navigateur, proxy, CDN), pour qu'aucun autre
 * visiteur ne reçoive une page sans bandeau de démonstration. Passe après le SessionListener de Symfony (-1000).
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -1100)]
final class ApercuBoutiqueReelleListener
{
    public function __construct(private ApercuBoutiqueReelle $apercu)
    {
    }

    public function __invoke(ResponseEvent $evenement): void
    {
        if (!$evenement->isMainRequest() || !$this->apercu->actif()) {
            return;
        }
        $reponse = $evenement->getResponse();
        $reponse->headers->set('Cache-Control', 'private, no-store');
        $reponse->setVary(array_values(array_unique([...$reponse->getVary(), 'Cookie'])));
    }
}
