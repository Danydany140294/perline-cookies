<?php

namespace App\Demo;

use App\Security\GardeDemo;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les deux comptes de démonstration (client et administrateur « démo »), pour que les visiteurs du site vitrine puissent
 * essayer les rôles. Identifiants lus dans les variables d'environnement (fichier .env, jamais dans Git) :
 * DEMO_CLIENT_EMAIL, DEMO_CLIENT_MDP, DEMO_ADMIN_EMAIL, DEMO_ADMIN_MDP. Un compte sans e-mail ou sans mot de passe
 * n'est pas créé et n'est pas affiché.
 */
final class ComptesDemo
{
    public function __construct(
        #[Autowire('%env(default::DEMO_CLIENT_EMAIL)%')] private ?string $clientEmail,
        #[Autowire('%env(default::DEMO_CLIENT_MDP)%')] private ?string $clientMotDePasse,
        #[Autowire('%env(default::DEMO_ADMIN_EMAIL)%')] private ?string $adminEmail,
        #[Autowire('%env(default::DEMO_ADMIN_MDP)%')] private ?string $adminMotDePasse,
    ) {
    }

    /** @return list<array{role: string, libelle: string, email: string, motDePasse: string, prenom: string}> */
    public function comptes(): array
    {
        $comptes = [];
        foreach ([
            [GardeDemo::ROLE_CLIENT_DEMO, 'Client', $this->clientEmail, $this->clientMotDePasse, 'Client'],
            [GardeDemo::ROLE_ADMIN_DEMO, 'Administrateur', $this->adminEmail, $this->adminMotDePasse, 'Admin'],
        ] as [$role, $libelle, $email, $motDePasse, $prenom]) {
            $email = strtolower(trim((string) $email));
            if ($email !== '' && (string) $motDePasse !== '') {
                $comptes[] = ['role' => $role, 'libelle' => $libelle, 'email' => $email, 'motDePasse' => (string) $motDePasse, 'prenom' => $prenom];
            }
        }

        return $comptes;
    }

    public function estCompteDemo(string $email): bool
    {
        $email = strtolower(trim($email));
        foreach ([$this->clientEmail, $this->adminEmail] as $demo) {
            if ($email !== '' && $email === strtolower(trim((string) $demo))) {
                return true;
            }
        }

        return false;
    }
}
