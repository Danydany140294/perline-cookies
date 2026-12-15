<?php

namespace App\Tests\Command;

use App\Command\DemoComptesCommand;
use App\Demo\ComptesDemo;
use App\Demo\InstallationComptesDemo;
use App\Entity\User;
use App\Security\GardeDemo;
use App\Service\IdentiteBoutique;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * app:demo:comptes : crée les deux comptes de démonstration sur une base déjà remplie, remet leur mot de passe à jour
 * au second passage, et ne modifie JAMAIS un compte existant qui n'est pas un compte de démonstration.
 */
final class DemoComptesCommandTest extends KernelTestCase
{
    private const CLIENT = 'demo-comptes-client@exemple.invalid';
    private const ADMIN = 'demo-comptes-admin@exemple.invalid';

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
        $this->em()->clear();
        foreach ($this->em()->getRepository(User::class)->findBy(['email' => [self::CLIENT, self::ADMIN]]) as $compte) {
            $this->em()->remove($compte);
        }
        $this->em()->flush();
    }

    private function lancer(string $mdpClient, string $mdpAdmin): CommandTester
    {
        $c = self::getContainer();
        $comptes = new ComptesDemo(self::CLIENT, $mdpClient, self::ADMIN, $mdpAdmin);
        $commande = new DemoComptesCommand(
            new InstallationComptesDemo($this->em(), $c->get(UserPasswordHasherInterface::class), $comptes),
            $c->get(IdentiteBoutique::class),
        );
        $testeur = new CommandTester($commande);
        $testeur->execute([]);

        return $testeur;
    }

    private function compte(string $email): ?User
    {
        $this->em()->clear();

        return $this->em()->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testCreePuisRemetAJourLesDeuxComptesSansAfficherLesMotsDePasse(): void
    {
        $testeur = $this->lancer('Client-Essai-2026', 'Admin-Essai-2026');
        self::assertSame(0, $testeur->getStatusCode(), $testeur->getDisplay());
        self::assertStringNotContainsString('Essai-2026', $testeur->getDisplay());
        $hacheur = self::getContainer()->get(UserPasswordHasherInterface::class);
        $client = $this->compte(self::CLIENT);
        $admin = $this->compte(self::ADMIN);
        self::assertInstanceOf(User::class, $client);
        self::assertInstanceOf(User::class, $admin);
        self::assertContains(GardeDemo::ROLE_CLIENT_DEMO, $client->getRoles());
        self::assertContains(GardeDemo::ROLE_ADMIN_DEMO, $admin->getRoles());
        self::assertNotContains('ROLE_ADMIN', $admin->getRoles());
        self::assertTrue($hacheur->isPasswordValid($client, 'Client-Essai-2026'));

        $testeur = $this->lancer('Client-Nouveau-2026', 'Admin-Essai-2026');
        self::assertSame(0, $testeur->getStatusCode(), $testeur->getDisplay());
        self::assertStringContainsString('remis à jour', $testeur->getDisplay());
        self::assertTrue($hacheur->isPasswordValid($this->compte(self::CLIENT), 'Client-Nouveau-2026'));
    }

    public function testNeModifieJamaisUnVraiCompteQuiPorteLaMemeAdresse(): void
    {
        $vrai = (new User())->setEmail(self::ADMIN)->setPrenom('Vrai')->setNom('Admin')->setRoles(['ROLE_ADMIN'])
            ->setPassword('hachage-intact')->setEmailVerifie(true);
        $this->em()->persist($vrai);
        $this->em()->flush();

        $testeur = $this->lancer('Client-Essai-2026', 'Admin-Essai-2026');

        self::assertSame(1, $testeur->getStatusCode());
        self::assertStringContainsString(self::ADMIN, $testeur->getDisplay());
        $apres = $this->compte(self::ADMIN);
        self::assertSame('hachage-intact', $apres->getPassword());
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $apres->getRoles());
    }

    public function testRefuseSansCompteConfigure(): void
    {
        $testeur = $this->lancer('', '');

        self::assertSame(1, $testeur->getStatusCode());
        self::assertStringContainsString('DEMO_CLIENT_MDP', $testeur->getDisplay());
    }
}
