<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Faker\Factory;

/**
 * Comptes des données de TEST (base jetable des tests, base locale de développement).
 *
 * Aucun mot de passe n'est écrit dans le code : ils sont lus dans les variables FIXTURES_MDP_CLIENTS
 * et FIXTURES_MDP_ADMIN (fichier .env.local, jamais suivi par Git ; les tests de bout en bout les tirent
 * au hasard à chaque lancement). Sans variable, le mot de passe est aléatoire et personne ne peut se connecter.
 * Toutes les adresses sont fictives (domaines réservés « .test » et « exemple.fr »).
 */
class UserFixtures extends Fixture
{
    public const EMAIL_ADMIN = 'admin@perline.test';

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');
        $mdpClients = self::motDePasse('FIXTURES_MDP_CLIENTS');

        for ($i = 0; $i < 15; $i++) {
            $user = new User();
            $user->setEmail(sprintf('client%02d@exemple.fr', $i + 1));
            $user->setNom($faker->lastName);
            $user->setPrenom($faker->firstName);
            $user->setTelephone($faker->numerify('06########'));
            $user->setRoles(['ROLE_USER']);
            $user->setPointsFidelite($faker->numberBetween(0, 2000));
            $user->setDateNaissance($faker->dateTimeBetween('-60 years', '-18 years'));
            if ($faker->boolean(50)) {
                $user->setAvatar('avatar' . $faker->numberBetween(1, 10) . '.jpg');
            }
            $user->setPassword($this->passwordHasher->hashPassword($user, $mdpClients));

            $manager->persist($user);
            $this->addReference('user_' . $i, $user);
        }

        // Compte administrateur des TESTS uniquement (jamais en production)
        $admin = new User();
        $admin->setEmail(self::EMAIL_ADMIN);
        $admin->setNom('Admin');
        $admin->setPrenom('Test');
        $admin->setTelephone('0601010101');
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPointsFidelite(5000);
        $admin->setDateNaissance(new \DateTime('1990-01-01'));
        $admin->setAvatar('admin-avatar.jpg');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, self::motDePasse('FIXTURES_MDP_ADMIN')));

        $manager->persist($admin);
        $this->addReference('user_admin', $admin);

        $manager->flush();
    }

    private static function motDePasse(string $variable): string
    {
        $valeur = $_SERVER[$variable] ?? $_ENV[$variable] ?? getenv($variable);

        return is_string($valeur) && $valeur !== '' ? $valeur : bin2hex(random_bytes(24));
    }
}
