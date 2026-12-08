<?php

namespace App\Tests\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** app:verifier-production refuse DEMO_INSCRIPTIONS_OUVERTES=1 (réservé aux tests de bout en bout). */
final class VerifierProductionCommandTest extends KernelTestCase
{
    private const LIGNE = 'Création de compte en démonstration';

    /** Valeur imposée par phpunit.xml.dist, remise en place après chaque test */
    private string|false $valeurInitiale = false;

    protected function setUp(): void
    {
        $this->valeurInitiale = $_SERVER['DEMO_INSCRIPTIONS_OUVERTES'] ?? false;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->definir($this->valeurInitiale === false ? null : $this->valeurInitiale);
    }

    public function testInscriptionsOuvertesRefusees(): void
    {
        $this->definir('1');
        $ligne = $this->ligne();

        $this->assertStringContainsString('REFUS', $ligne);
        $this->assertStringContainsString('DEMO_INSCRIPTIONS_OUVERTES=1', $ligne);
    }

    public function testInscriptionsFermeesAcceptees(): void
    {
        $this->definir('0');

        $this->assertStringContainsString('OK', $this->ligne());
    }

    private function definir(?string $valeur): void
    {
        if ($valeur === null) {
            unset($_SERVER['DEMO_INSCRIPTIONS_OUVERTES'], $_ENV['DEMO_INSCRIPTIONS_OUVERTES']);
            putenv('DEMO_INSCRIPTIONS_OUVERTES');

            return;
        }
        $_SERVER['DEMO_INSCRIPTIONS_OUVERTES'] = $_ENV['DEMO_INSCRIPTIONS_OUVERTES'] = $valeur;
        putenv('DEMO_INSCRIPTIONS_OUVERTES=' . $valeur);
    }

    /** La ligne du tableau consacrée à la création de compte en démonstration */
    private function ligne(): string
    {
        $testeur = new CommandTester((new Application(self::bootKernel()))->find('app:verifier-production'));
        $testeur->execute([]);
        foreach (explode("\n", $testeur->getDisplay()) as $ligne) {
            if (str_contains($ligne, self::LIGNE)) {
                return $ligne;
            }
        }
        $this->fail('Ligne « ' . self::LIGNE . ' » absente de la vérification.');
    }
}
