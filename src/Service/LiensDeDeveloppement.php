<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Décide si un lien secret (réinitialisation du mot de passe, confirmation d'adresse) peut être AFFICHÉ à l'écran pour
 * faciliter les essais sur le poste du développeur. Trois conditions réunies, sinon jamais : environnement « dev »,
 * mode débogage, ET site ouvert sur une adresse locale. En production, le lien n'apparaît donc pas même si le mode
 * démonstration est activé ou si l'environnement a été mal configuré sur le serveur.
 */
final class LiensDeDeveloppement
{
    private const HOTES_LOCAUX = ['127.0.0.1', 'localhost', '::1', '[::1]'];

    public function __construct(
        #[Autowire('%kernel.environment%')] private readonly string $environnement,
        #[Autowire('%kernel.debug%')] private readonly bool $debogage,
    ) {
    }

    public function autorises(Request $requete): bool
    {
        if ('dev' !== $this->environnement || !$this->debogage) {
            return false;
        }

        $hote = strtolower($requete->getHost());

        return \in_array($hote, self::HOTES_LOCAUX, true) || str_ends_with($hote, '.localhost') || str_ends_with($hote, '.test');
    }
}
