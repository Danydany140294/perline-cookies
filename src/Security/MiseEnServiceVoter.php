<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès à la page « Mise en service », vérifié côté serveur (pas seulement un lien masqué) :
 * - MISE_EN_SERVICE : l'administrateur principal seulement (BOUTIQUE_ADMIN_PRINCIPAL), jamais un compte de démonstration ;
 * - MISE_EN_SERVICE_EXPLICATION : variable non renseignée, un vrai administrateur peut lire la page qui explique pourquoi
 *   personne n'y a accès (aucun bouton). Un compte de démonstration n'y a jamais accès.
 *
 * @extends Voter<string, mixed>
 */
final class MiseEnServiceVoter extends Voter
{
    public const ACCES = 'MISE_EN_SERVICE';
    public const EXPLICATION = 'MISE_EN_SERVICE_EXPLICATION';

    public function __construct(private AdminPrincipal $adminPrincipal)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCES === $attribute || self::EXPLICATION === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $utilisateur = $token->getUser();
        if (self::ACCES === $attribute) {
            return $this->adminPrincipal->estAdminPrincipal($utilisateur);
        }

        return !$this->adminPrincipal->configure() && $utilisateur instanceof User && !$utilisateur->isAnonymise()
            && AdminPrincipal::estVraiAdmin($utilisateur);
    }
}
