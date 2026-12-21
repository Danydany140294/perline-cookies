<?php

namespace App\Tests\Command;

use App\Service\ParametresBoutique;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:verifier-production en boutique réelle (bascule de la page « Mise en service ») : les exigences du mode réel
 * (identité légale, contact, pages légales) deviennent bloquantes ; les comptes de démonstration sont désactivés, pas à supprimer.
 */
final class VerifierProductionModeReelTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        static::getContainer()->get(Connection::class)->executeStatement("DELETE FROM parametre_boutique WHERE cle IN ('boutique.mode_demo', 'boutique.mode_reel_depuis')");
        parent::tearDown();
    }

    /** @return array<string, string> nom du point => ligne du tableau */
    private function lignes(): array
    {
        $testeur = new CommandTester((new Application(self::$kernel))->find('app:verifier-production'));
        $testeur->execute([]);
        $lignes = [];
        foreach (explode("\n", $testeur->getDisplay()) as $ligne) {
            foreach (['SIRET', 'E-mail de contact réel', 'CGV et mentions légales remplies', 'Comptes de démonstration', 'Mode'] as $nom) {
                if (str_starts_with(trim($ligne), $nom.' ')) {
                    $lignes[$nom] = $ligne;
                }
            }
        }

        return $lignes;
    }

    public function testEnDemonstrationLesExigencesNeSontQueDesConseils(): void
    {
        self::bootKernel();
        $lignes = $this->lignes();
        $this->assertStringContainsString('À VOIR', $lignes['SIRET']);
        $this->assertStringContainsString('démonstration', $lignes['Mode']);
    }

    public function testEnBoutiqueReelleLesExigencesBloquent(): void
    {
        self::bootKernel();
        static::getContainer()->get(ParametresBoutique::class)->definirModeDemo(false, new \DateTimeImmutable());
        self::ensureKernelShutdown();
        self::bootKernel();

        $lignes = $this->lignes();
        $this->assertStringContainsString('REFUS', $lignes['SIRET']);
        $this->assertStringContainsString('REFUS', $lignes['E-mail de contact réel']);
        $this->assertStringContainsString('REFUS', $lignes['CGV et mentions légales remplies']);
        $this->assertStringContainsString('OK', $lignes['Comptes de démonstration']);
        $this->assertStringContainsString('désactivé', $lignes['Comptes de démonstration']);
        $this->assertStringContainsString('boutique réelle', $lignes['Mode']);
    }
}
