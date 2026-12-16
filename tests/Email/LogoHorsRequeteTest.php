<?php

namespace App\Tests\Email;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Mime\BodyRendererInterface;

/**
 * Un e-mail rendu HORS requête (comme par le worker Messenger) affiche le logo avec l'adresse publique du site
 * (DEFAULT_URI) : jamais un src vide ni http://localhost.
 */
final class LogoHorsRequeteTest extends KernelTestCase
{
    private const ADRESSE = 'https://boutique.exemple.fr';

    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['DEFAULT_URI'], $_ENV['DEFAULT_URI']);
        putenv('DEFAULT_URI');
    }

    public function testLeLogoUtiliseDefaultUriHorsRequete(): void
    {
        $_SERVER['DEFAULT_URI'] = $_ENV['DEFAULT_URI'] = self::ADRESSE;
        putenv('DEFAULT_URI='.self::ADRESSE);
        self::bootKernel();
        $this->assertNull(self::getContainer()->get(RequestStack::class)->getMainRequest(), 'Rendu hors requête, comme le worker.');

        // Même rendu que le mailer : TemplatedEmail + moteur de rendu des e-mails
        $email = (new TemplatedEmail())
            ->htmlTemplate('emails/notification_securite.html.twig')
            ->context(['titre' => 'Mot de passe modifié', 'texte' => 'Votre mot de passe vient d\'être modifié.']);
        self::getContainer()->get(BodyRendererInterface::class)->render($email);

        $this->assertSame(1, preg_match('/<img src="([^"]*)"/', (string) $email->getHtmlBody(), $trouve), 'Logo présent dans l\'e-mail.');
        $this->assertStringStartsWith(self::ADRESSE.'/', $trouve[1]);
        $this->assertStringEndsWith('perline-email-240.png', $trouve[1]);
    }

    /** @return iterable<string, array{string, int}> */
    public static function logosPng(): iterable
    {
        yield 'logo 240 px' => ['perline-email-240.png', 240];
        yield 'logo 480 px' => ['perline-email-480.png', 480];
    }

    /**
     * Le logo des e-mails est un vrai PNG, aux bonnes largeurs, et léger.
     *
     * @dataProvider logosPng
     */
    public function testLeLogoPngPourLesEmailsExisteEtEstUnVraiPng(string $fichier, int $largeur): void
    {
        $chemin = \dirname(__DIR__, 2).'/public/asset/'.$fichier;
        $this->assertFileExists($chemin);
        $contenu = (string) file_get_contents($chemin);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($contenu, 0, 8), 'Signature PNG attendue.');
        [$l, $h] = getimagesize($chemin) ?: [0, 0];
        $this->assertSame($largeur, $l);
        $this->assertGreaterThan(0, $h);
        $this->assertLessThan(250 * 1024, \strlen($contenu), 'Le logo des e-mails doit rester léger.');
    }
}
