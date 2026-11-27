<?php

namespace App\Tests\Service;

use App\Service\LiensDeDeveloppement;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/** Sécurité : un lien de réinitialisation ou de confirmation n'est JAMAIS affiché en production. */
class LiensDeDeveloppementTest extends TestCase
{
    private function requete(string $hote): Request
    {
        return Request::create('http://' . $hote . '/reset-password');
    }

    /** @dataProvider casRefuses */
    public function testJamaisAutorise(string $environnement, bool $debogage, string $hote): void
    {
        $this->assertFalse((new LiensDeDeveloppement($environnement, $debogage))->autorises($this->requete($hote)));
    }

    public static function casRefuses(): iterable
    {
        yield 'production' => ['prod', false, 'perlinecookies.com'];
        yield 'production ouverte en local' => ['prod', false, '127.0.0.1'];
        yield 'production avec débogage' => ['prod', true, 'localhost'];
        yield 'dev sans débogage' => ['dev', false, '127.0.0.1'];
        yield 'serveur public laissé en dev par erreur' => ['dev', true, 'perlinecookies.com'];
        yield 'adresse IP publique en dev' => ['dev', true, '203.0.113.10'];
        yield 'nom qui contient localhost' => ['dev', true, 'localhost.exemple.com'];
        yield 'tests' => ['test', true, '127.0.0.1'];
        yield 'essais de bout en bout' => ['e2e', true, '127.0.0.1'];
    }

    public function testAutoriseSeulementEnDeveloppementLocal(): void
    {
        foreach (['127.0.0.1:8001', 'localhost:8000', 'boutique.test'] as $hote) {
            $this->assertTrue((new LiensDeDeveloppement('dev', true))->autorises($this->requete($hote)), $hote);
        }
    }

    /** La page « Email envoyé ! » ne rend jamais le bloc du lien hors développement, même si la session en contient un. */
    public function testLeGabaritNeMontreLeLienQuEnDeveloppement(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../templates/reset_password/check_email.html.twig');

        $this->assertMatchesRegularExpression('/\{% if app\.environment == \'dev\' %\}\s*\{% for message in app\.flashes\(\'reset_link\'\) %\}/', $source);
        $this->assertSame(1, substr_count($source, "app.flashes('reset_link')"));
    }

    /** Aucun autre gabarit n'affiche de lien secret : le lien de confirmation d'adresse n'existe que dans l'e-mail. */
    public function testAucunGabaritDeSiteNAfficheLeLienDeConfirmation(): void
    {
        $racine = __DIR__ . '/../../templates';
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            $chemin = str_replace('\\', '/', $fichier->getPathname());
            if (str_contains($chemin, '/emails/') || str_ends_with($chemin, '/email.html.twig')) {
                continue;
            }
            $contenu = (string) file_get_contents($chemin);
            $this->assertStringNotContainsString("path('app_verifier_email'", $contenu, $chemin);
            $this->assertStringNotContainsString("url('app_verifier_email'", $contenu, $chemin);
            $this->assertStringNotContainsString("url('app_reset_password', {token", $contenu, $chemin);
        }
    }
}
