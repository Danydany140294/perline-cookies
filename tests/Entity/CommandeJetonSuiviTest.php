<?php

namespace App\Tests\Entity;

use App\Entity\Commande;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

/** Plan n° 43/44 : lien de suivi d'une commande sans compte (jeton long, aléatoire, à durée de vie limitée). */
class CommandeJetonSuiviTest extends TestCase
{
    private function invite(): Commande
    {
        return (new Commande())->setInvite('camille@exemple.invalid', 'Camille Essai', '0600000000');
    }

    public function testJetonLongAleatoireEtSeuleLEmpreinteEstGardee(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-13 10:00:00');
        $commande = $this->invite();
        $jeton = $commande->creerJetonSuivi($maintenant, 60);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $jeton, '256 bits en base64url');
        self::assertSame(hash('sha256', $jeton), $commande->getJetonSuiviEmpreinte());
        self::assertNotSame($jeton, $commande->getJetonSuiviEmpreinte());
        self::assertNotSame($jeton, $this->invite()->creerJetonSuivi($maintenant, 60), 'Deux jetons ne se ressemblent jamais');
        self::assertEquals($maintenant->modify('+60 days'), $commande->getJetonSuiviExpireLe());
    }

    public function testValiditeEtExpiration(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-13 10:00:00');
        $commande = $this->invite();
        $jeton = $commande->creerJetonSuivi($maintenant, 60);

        self::assertTrue($commande->jetonSuiviValide($jeton, $maintenant));
        self::assertTrue($commande->jetonSuiviValide($jeton, $maintenant->modify('+59 days')));
        self::assertFalse($commande->jetonSuiviValide($jeton, $maintenant->modify('+60 days +1 second')), 'Expiré');
        self::assertFalse($commande->jetonSuiviValide($jeton . 'x', $maintenant));
        self::assertFalse($commande->jetonSuiviValide('', $maintenant));
        self::assertFalse($this->invite()->jetonSuiviValide($jeton, $maintenant), 'Le jeton d\'une commande n\'ouvre pas une autre');
    }

    public function testUnNouveauLienRemplaceLAncien(): void
    {
        $maintenant = new \DateTimeImmutable('2026-12-13 10:00:00');
        $commande = $this->invite();
        $ancien = $commande->creerJetonSuivi($maintenant, 60);
        $nouveau = $commande->creerJetonSuivi($maintenant, 60);

        self::assertFalse($commande->jetonSuiviValide($ancien, $maintenant));
        self::assertTrue($commande->jetonSuiviValide($nouveau, $maintenant));
    }

    public function testCoordonneesDuClientAvecOuSansCompte(): void
    {
        $invite = $this->invite();
        self::assertTrue($invite->isInvite());
        self::assertSame('camille@exemple.invalid', $invite->getEmailClient());
        self::assertSame('Camille Essai', $invite->getNomClient());

        $avecCompte = (new Commande())->setUser((new User())->setEmail('client@exemple.invalid')->setPrenom('Alex')->setNom('Martin'));
        self::assertFalse($avecCompte->isInvite());
        self::assertSame('client@exemple.invalid', $avecCompte->getEmailClient());
    }
}
