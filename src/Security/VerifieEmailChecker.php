<?php

namespace App\Security;

use App\Entity\User;
use App\Service\IdentiteBoutique;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Un compte dont l'adresse e-mail n'est pas confirmée ne peut pas se connecter. En boutique réelle, les comptes de
 * démonstration sont désactivés (gardés en base, mais aucune connexion, même par « se souvenir de moi »).
 */
class VerifieEmailChecker implements UserCheckerInterface
{
    public const MESSAGE_DEMO_DESACTIVE = 'Ce compte de démonstration est désactivé : la boutique est ouverte.';

    public function __construct(private IdentiteBoutique $boutique)
    {
    }

    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->isAnonymise()) {
            throw new CustomUserMessageAccountStatusException('Ce compte a été supprimé.');
        }
        if ($user instanceof User && GardeDemo::estCompteDemo($user) && !$this->boutique->modeDemo()) {
            throw new CustomUserMessageAccountStatusException(self::MESSAGE_DEMO_DESACTIVE);
        }
        if ($user instanceof User && !$user->isEmailVerifie()) {
            throw new CustomUserMessageAccountStatusException('Votre adresse e-mail n\'est pas encore confirmée : cliquez sur le lien reçu par e-mail (pensez à vérifier vos courriers indésirables).');
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
