<?php

namespace App\EventListener;

use App\Service\IdentiteBoutique;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Mode démonstration : chaque réponse demande aux moteurs de recherche de ne rien indexer (en plus du robots.txt) ;
 * une fausse boutique ne doit jamais apparaître dans les résultats. En mode réel : rien n'est ajouté.
 */
#[AsEventListener(event: KernelEvents::RESPONSE)]
class RobotsDemoListener
{
    public function __construct(private IdentiteBoutique $boutique)
    {
    }

    public function __invoke(ResponseEvent $evenement): void
    {
        if ($evenement->isMainRequest() && $this->boutique->modeDemo()) {
            $evenement->getResponse()->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }
    }
}
