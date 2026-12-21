<?php

namespace App\Security;

use App\Demo\ComptesDemo;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * L'administrateur principal : le seul compte qui voit la page « Mise en service » (aperçu de la boutique réelle et
 * bascule démonstration / boutique réelle). Son adresse n'est écrite nulle part dans le code : elle vient de la
 * variable d'environnement BOUTIQUE_ADMIN_PRINCIPAL (fichier .env du serveur). Variable absente ou vide : personne.
 *
 * Il faut, en plus de l'adresse : un vrai rôle ROLE_ADMIN écrit sur le compte (pas hérité), aucun rôle de
 * démonstration, un compte qui n'est pas un compte de démonstration et qui n'a pas été supprimé.
 */
final class AdminPrincipal
{
    public function __construct(
        private ComptesDemo $comptesDemo,
        #[Autowire('%env(default::BOUTIQUE_ADMIN_PRINCIPAL)%')] private ?string $adresse,
    ) {
    }

    public static function normaliser(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    /** La variable d'environnement est-elle renseignée ? */
    public function configure(): bool
    {
        return '' !== self::normaliser($this->adresse);
    }

    public function estAdminPrincipal(mixed $utilisateur): bool
    {
        if (!$this->configure() || !$utilisateur instanceof User || $utilisateur->isAnonymise()) {
            return false;
        }

        return self::estVraiAdmin($utilisateur)
            && !$this->comptesDemo->estCompteDemo((string) $utilisateur->getEmail())
            && hash_equals(self::normaliser($this->adresse), self::normaliser($utilisateur->getEmail()));
    }

    /** ROLE_ADMIN écrit sur le compte, sans aucun rôle de démonstration (ROLE_ADMIN_DEMO hérite de ROLE_ADMIN : refusé). */
    public static function estVraiAdmin(UserInterface $utilisateur): bool
    {
        $roles = $utilisateur->getRoles();

        return \in_array('ROLE_ADMIN', $roles, true)
            && !\in_array(GardeDemo::ROLE_ADMIN_DEMO, $roles, true)
            && !\in_array(GardeDemo::ROLE_CLIENT_DEMO, $roles, true);
    }
}
