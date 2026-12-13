<?php

namespace App\Tests\Command;

use App\Command\CreerAdminCommand;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** app:creer-admin : compte administrateur confirmé, mot de passe haché et jamais affiché ; mot de passe faible refusé. */
final class CreerAdminCommandTest extends KernelTestCase
{
    private const EMAIL = 'admin.creer.test@exemple.fr';
    private const MDP = 'Solide-Mdp-2026';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->nettoyer();
    }

    protected function tearDown(): void
    {
        $this->nettoyer();
        parent::tearDown();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function nettoyer(): void
    {
        foreach ($this->em()->getRepository(User::class)->findBy(['email' => self::EMAIL]) as $compte) {
            $this->em()->remove($compte);
        }
        $this->em()->flush();
    }

    public function testLaRegleDuMotDePasse(): void
    {
        self::assertTrue(CreerAdminCommand::motDePasseSolide('Solide-Mdp-2026'));
        self::assertFalse(CreerAdminCommand::motDePasseSolide('Court-1A'));          // moins de 12 caractères
        self::assertFalse(CreerAdminCommand::motDePasseSolide('sans-majuscule-2026'));
        self::assertFalse(CreerAdminCommand::motDePasseSolide('SANS-MINUSCULE-2026'));
        self::assertFalse(CreerAdminCommand::motDePasseSolide('Sans-Chiffre-Aucun'));
    }

    /** @param list<string> $reponses */
    private function lancer(array $reponses): CommandTester
    {
        if (\PHP_OS_FAMILY === 'Windows') {
            // Sous Windows, Symfony lit la saisie masquée au clavier (hiddeninput.exe) et ignore les réponses préparées.
            self::markTestSkipped('Saisie masquée : testée sous Linux (intégration continue).');
        }
        $testeur = new CommandTester((new Application(self::$kernel))->find('app:creer-admin'));
        $testeur->setInputs($reponses);
        $testeur->execute([]);

        return $testeur;
    }

    public function testCreeUnAdministrateurAvecUnMotDePasseHacheEtJamaisAffiche(): void
    {
        $testeur = $this->lancer([self::EMAIL, 'Dany', 'Test', self::MDP, self::MDP]);

        self::assertSame(0, $testeur->getStatusCode(), $testeur->getDisplay());
        $this->em()->clear();
        $admin = $this->em()->getRepository(User::class)->findOneBy(['email' => self::EMAIL]);
        self::assertInstanceOf(User::class, $admin);
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertNotSame(self::MDP, $admin->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($admin, self::MDP));
        self::assertStringNotContainsString(self::MDP, $testeur->getDisplay());
    }

    public function testRefuseUnMotDePasseFaible(): void
    {
        $testeur = $this->lancer([self::EMAIL, 'Dany', 'Test', 'court1A', 'court1A']);

        self::assertSame(1, $testeur->getStatusCode());
        self::assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => self::EMAIL]));
    }
}
