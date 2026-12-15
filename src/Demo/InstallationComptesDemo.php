<?php

namespace App\Demo;

use App\Entity\Adresse;
use App\Entity\User;
use App\Security\GardeDemo;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée (ou remet à jour) les deux comptes de démonstration lus dans .env (ComptesDemo), sur n'importe quelle base :
 * un compte absent est créé, un compte de démonstration existant reçoit le mot de passe de .env. Un compte existant qui
 * n'est PAS un compte de démonstration (vrai client, administrateur...) n'est jamais modifié : il est signalé.
 * Utilisé par app:demo:installer (base vide) et app:demo:comptes (base déjà remplie).
 */
final class InstallationComptesDemo
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hacheur,
        private ComptesDemo $comptes,
    ) {
    }

    /**
     * @return array{client: ?User, crees: list<string>, misAJour: list<string>, refuses: list<string>}
     */
    public function installer(): array
    {
        $resultat = ['client' => null, 'crees' => [], 'misAJour' => [], 'refuses' => []];
        foreach ($this->comptes->comptes() as $compte) {
            $utilisateur = $this->em->getRepository(User::class)->findOneBy(['email' => $compte['email']]);
            if ($utilisateur instanceof User) {
                if (!\in_array($compte['role'], $utilisateur->getRoles(), true)) {
                    $resultat['refuses'][] = $compte['email'];
                    continue;
                }
                $utilisateur->setPassword($this->hacheur->hashPassword($utilisateur, $compte['motDePasse']));
                $resultat['misAJour'][] = $compte['email'];
            } else {
                $utilisateur = (new User())->setEmail($compte['email'])->setPrenom($compte['prenom'])->setNom('Démo')
                    ->setRoles([$compte['role']])->setEmailVerifie(true)->setDateInscription(new \DateTime('-60 days'));
                $utilisateur->setPassword($this->hacheur->hashPassword($utilisateur, $compte['motDePasse']));
                if (GardeDemo::ROLE_CLIENT_DEMO === $compte['role']) {
                    $adresse = (new Adresse())->setNom('Domicile')->setRue('1 rue de la Démonstration')->setCodePostal('69002')
                        ->setVille('Lyon')->setPays('France')->setTelephone('0639980999')->setParDefaut(true);
                    $utilisateur->addAdresse($adresse);
                    $this->em->persist($adresse);
                }
                $this->em->persist($utilisateur);
                $resultat['crees'][] = $compte['email'];
            }
            if (GardeDemo::ROLE_CLIENT_DEMO === $compte['role']) {
                $resultat['client'] = $utilisateur;
            }
        }
        $this->em->flush();

        return $resultat;
    }
}
