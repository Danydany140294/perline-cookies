<?php

namespace App\Tests\Service;

use App\Service\ParametresBoutique;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** Lot 10 : réglages de la page d'accueil (disposition, photos) dans les Paramètres : sans migration, toujours valides. */
class ParametresAccueilTest extends TestCase
{
    private const BOUTIQUE = ['accueil' => ['disposition' => 'a', 'photos' => 'mixte']];

    /** @param list<array{cle: string, valeur: string}> $lignes */
    private function parametres(array $lignes): ParametresBoutique
    {
        $connexion = $this->createMock(Connection::class);
        $connexion->method('fetchAllAssociative')->willReturn($lignes);

        return new ParametresBoutique($connexion, self::BOUTIQUE, [], []);
    }

    public function testParDefautDispositionAEtTroisPhotos(): void
    {
        $this->assertSame(['disposition' => 'a', 'photos' => 'mixte'], $this->parametres([])->accueil());
    }

    public function testLesChoixEnregistresSontPrisEnCompte(): void
    {
        $p = $this->parametres([['cle' => 'boutique.accueil.disposition', 'valeur' => '"b"'], ['cle' => 'boutique.accueil.photos', 'valeur' => '"photos"']]);

        $this->assertSame(['disposition' => 'b', 'photos' => 'photos'], $p->accueil());
    }

    public function testUneValeurInconnueRetombeSurLeDefaut(): void
    {
        $p = $this->parametres([['cle' => 'boutique.accueil.disposition', 'valeur' => '"z"'], ['cle' => 'boutique.accueil.photos', 'valeur' => '"tout"']]);

        $this->assertSame(['disposition' => 'a', 'photos' => 'mixte'], $p->accueil());
    }

    public function testLesDeuxChampsSontDeclaresDansLesParametresEtLaConfiguration(): void
    {
        $this->assertSame('choix', ParametresBoutique::CHAMPS['boutique.accueil.disposition']['type']);
        $this->assertSame(array_keys(ParametresBoutique::ACCUEIL_PHOTOS), ['mixte', 'photos', 'couleurs']);
        $yaml = Yaml::parseFile(\dirname(__DIR__, 2) . '/config/boutique.yaml');
        $this->assertSame(['disposition' => 'a', 'photos' => 'mixte'], $yaml['parameters']['boutique']['accueil']);
    }
}
