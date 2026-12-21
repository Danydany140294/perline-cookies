<?php

namespace App\Tests\Support;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Outils des tests de la page « Mise en service » : variables d'environnement posées le temps d'un test (puis remises
 * comme avant), comptes jetables en @exemple.invalid (supprimés après le test), nettoyage du mode et du journal.
 * Aucune adresse réelle : l'administrateur principal des tests est un compte fictif tiré au hasard.
 * À utiliser dans une classe qui étend WebTestCase.
 */
trait AvecMiseEnService
{
    private const MOTIF_COMPTES = 'mise-en-service-%@exemple.invalid';
    private const MOT_DE_PASSE = 'MotDePasseDeTest-42';

    /** @var array<string, string|false|null> valeurs d'origine des variables modifiées */
    private array $variablesOrigine = [];

    protected function definirVariable(string $nom, ?string $valeur): void
    {
        if (!\array_key_exists($nom, $this->variablesOrigine)) {
            $this->variablesOrigine[$nom] = $_SERVER[$nom] ?? null;
        }
        self::ecrireVariable($nom, $valeur);
    }

    private static function ecrireVariable(string $nom, string|false|null $valeur): void
    {
        if (null === $valeur || false === $valeur) {
            unset($_SERVER[$nom], $_ENV[$nom]);
            putenv($nom);

            return;
        }
        $_SERVER[$nom] = $_ENV[$nom] = $valeur;
        putenv($nom.'='.$valeur);
    }

    protected function restaurerVariables(): void
    {
        foreach ($this->variablesOrigine as $nom => $valeur) {
            self::ecrireVariable($nom, $valeur);
        }
        $this->variablesOrigine = [];
    }

    /** @param list<string> $roles */
    protected function creerCompte(array $roles): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = (new User())->setEmail(str_replace('%', bin2hex(random_bytes(5)), self::MOTIF_COMPTES))->setNom('Essai')->setPrenom('Mise')
            ->setRoles($roles)->setEmailVerifie(true);
        $compte->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($compte, self::MOT_DE_PASSE));
        $em->persist($compte);
        $em->flush();

        return $compte;
    }

    /** Un vrai administrateur, désigné administrateur principal par la variable d'environnement. */
    protected function creerAdminPrincipal(): User
    {
        $compte = $this->creerCompte(['ROLE_ADMIN']);
        $this->definirVariable('BOUTIQUE_ADMIN_PRINCIPAL', '  '.strtoupper((string) $compte->getEmail()).' '); // casse et espaces ignorés

        return $compte;
    }

    protected function nettoyerMiseEnService(): void
    {
        $cnx = static::getContainer()->get(Connection::class);
        $cnx->executeStatement("DELETE FROM parametre_boutique WHERE cle IN ('boutique.mode_demo', 'boutique.mode_reel_depuis')");
        $cnx->executeStatement("DELETE FROM journal_admin WHERE action = 'mise_en_service'");
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.email LIKE :e')->setParameter('e', self::MOTIF_COMPTES)->execute();
        $this->restaurerVariables();
    }

    protected function compter(string $sql): int
    {
        return (int) static::getContainer()->get(Connection::class)->fetchOne($sql);
    }
}
