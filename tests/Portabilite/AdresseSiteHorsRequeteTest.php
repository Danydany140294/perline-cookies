<?php

namespace App\Tests\Portabilite;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Hors requête HTTP (worker des e-mails, tâches planifiées), les URL absolues utilisent DEFAULT_URI :
 * jamais http://localhost sur le serveur (lien de réinitialisation du mot de passe, logo des e-mails).
 */
final class AdresseSiteHorsRequeteTest extends KernelTestCase
{
    private const ADRESSE = 'https://boutique.exemple.fr';

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['DEFAULT_URI'], $_ENV['DEFAULT_URI']);
        putenv('DEFAULT_URI');
    }

    public function testUrlAbsolueHorsRequeteUtiliseDefaultUri(): void
    {
        $_SERVER['DEFAULT_URI'] = $_ENV['DEFAULT_URI'] = self::ADRESSE;
        putenv('DEFAULT_URI=' . self::ADRESSE);
        self::bootKernel();

        /** @var UrlGeneratorInterface $routeur */
        $routeur = self::getContainer()->get(UrlGeneratorInterface::class);
        $lien = $routeur->generate('app_reset_password', ['token' => 'abc'], UrlGeneratorInterface::ABSOLUTE_URL);

        $this->assertSame(self::ADRESSE . '/reset-password/reset/abc', $lien);
    }
}
