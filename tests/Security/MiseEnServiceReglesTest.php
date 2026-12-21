<?php

namespace App\Tests\Security;

use App\Demo\ComptesDemo;
use App\Entity\User;
use App\Security\AdminPrincipal;
use App\Security\GardeDemo;
use App\Security\VerifieEmailChecker;
use App\Service\ApercuBoutiqueReelle;
use App\Service\ControleMiseEnService;
use App\Service\IdentiteBoutique;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

/** Règles de la mise en service, sans base de données. Adresses fictives (@exemple.invalid) uniquement. */
final class MiseEnServiceReglesTest extends TestCase
{
    private const PRINCIPAL = 'principal@exemple.invalid';

    private static function compte(string $email, array $roles): User
    {
        return (new User())->setEmail($email)->setRoles($roles)->setEmailVerifie(true);
    }

    private static function adminPrincipal(?string $variable, ?string $adminDemo = null): AdminPrincipal
    {
        return new AdminPrincipal(new ComptesDemo(null, null, $adminDemo, null === $adminDemo ? null : 'x'), $variable);
    }

    public function testAdministrateurPrincipal(): void
    {
        $regle = self::adminPrincipal('  Principal@Exemple.INVALID ');
        $this->assertTrue($regle->configure());
        $this->assertTrue($regle->estAdminPrincipal(self::compte(self::PRINCIPAL, ['ROLE_ADMIN'])), 'casse et espaces ignorés');
        $this->assertFalse($regle->estAdminPrincipal(self::compte('autre@exemple.invalid', ['ROLE_ADMIN'])), 'autre administrateur');
        $this->assertFalse($regle->estAdminPrincipal(self::compte(self::PRINCIPAL, ['ROLE_GESTIONNAIRE'])), 'pas administrateur');
        $this->assertFalse($regle->estAdminPrincipal(self::compte(self::PRINCIPAL, [GardeDemo::ROLE_ADMIN_DEMO])), 'administrateur de démonstration');
        $this->assertFalse($regle->estAdminPrincipal(self::compte(self::PRINCIPAL, ['ROLE_ADMIN', GardeDemo::ROLE_ADMIN_DEMO])), 'rôle de démonstration en plus');
        $this->assertFalse($regle->estAdminPrincipal(null));
        $this->assertFalse(self::adminPrincipal(self::PRINCIPAL, self::PRINCIPAL)->estAdminPrincipal(self::compte(self::PRINCIPAL, ['ROLE_ADMIN'])), 'compte de démonstration (DEMO_ADMIN_EMAIL)');
    }

    public function testVariableVideOuAbsentePersonne(): void
    {
        foreach (['', '   ', null] as $variable) {
            $regle = self::adminPrincipal($variable);
            $this->assertFalse($regle->configure());
            $this->assertFalse($regle->estAdminPrincipal(self::compte(self::PRINCIPAL, ['ROLE_ADMIN'])));
            $this->assertFalse($regle->estAdminPrincipal(self::compte('', ['ROLE_ADMIN'])), 'une adresse vide ne correspond jamais');
        }
    }

    public function testApercuOublieSiLUtilisateurChange(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $session->set(ApercuBoutiqueReelle::CLE_SESSION, true);
        $requete = new Request();
        $requete->setSession($session);
        $pile = new RequestStack();
        $pile->push($requete);

        $principal = self::compte(self::PRINCIPAL, ['ROLE_ADMIN']);
        $securite = $this->createMock(Security::class);
        $securite->method('getUser')->willReturnOnConsecutiveCalls($principal, self::compte('autre@exemple.invalid', ['ROLE_ADMIN']), $principal);
        $apercu = new ApercuBoutiqueReelle($pile, $securite, self::adminPrincipal(self::PRINCIPAL));

        $this->assertTrue($apercu->actif());
        $this->assertFalse($apercu->actif(), 'un autre utilisateur dans la même session : ignoré');
        $this->assertFalse($session->has(ApercuBoutiqueReelle::CLE_SESSION), 'et oublié');
        $this->assertFalse($apercu->actif(), 'même si l\'administrateur principal revient');
    }

    public function testApercuSansSessionNeCreeAucuneSession(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($session);
        $pile = new RequestStack();
        $pile->push($requete);
        $securite = $this->createMock(Security::class);
        $apercu = new ApercuBoutiqueReelle($pile, $securite, self::adminPrincipal(self::PRINCIPAL));

        $this->assertFalse($apercu->actif());
        $this->assertFalse($session->isStarted(), 'un visiteur anonyme ne reçoit pas de session pour rien');
    }

    public function testPrefixesSansJamaisLaValeur(): void
    {
        $secret = 'sk_test_'.str_repeat('a1B2', 10);
        $this->assertSame('sk_test', ControleMiseEnService::prefixe($secret));
        $this->assertSame('pk_live', ControleMiseEnService::prefixe('pk_live_'.str_repeat('Z', 30)));
        $this->assertSame('absente', ControleMiseEnService::prefixe('  '));
        $this->assertSame('format inconnu', ControleMiseEnService::prefixe('n-importe-quoi'));
        $this->assertSame('whsec (valeur d\'exemple)', ControleMiseEnService::prefixe('whsec_a-remplacer'));
        $this->assertStringNotContainsString('a1B2', ControleMiseEnService::prefixe($secret));
    }

    public function testListeDeControleNeMontreAucunSecret(): void
    {
        $secrete = 'sk_live_'.str_repeat('Secr3t', 6);
        $webhook = 'whsec_'.str_repeat('W3bh00k', 5);
        $dsn = 'smtp://utilisateur:MotDePasseSmtp42@smtp.exemple.invalid:587';
        $controle = new ControleMiseEnService(new IdentiteBoutique(['email_contact' => 'contact@exemple.invalid']), 'pk_live_'.str_repeat('P', 30), $secrete, $webhook, $dsn, 'https://boutique.exemple.invalid', '', '');
        $texte = json_encode($controle->points(), JSON_UNESCAPED_UNICODE);
        foreach ([$secrete, $webhook, 'MotDePasseSmtp42', 'Secr3t', 'W3bh00k', 'contact@exemple.invalid'] as $interdit) {
            $this->assertStringNotContainsString($interdit, (string) $texte);
        }
        $points = array_column($controle->points(), 'ok', 'cle');
        $this->assertTrue($points['stripe_cles']);
        $this->assertTrue($points['stripe_webhook']);
        $this->assertFalse($points['identite_email'], 'exemple.invalid n\'est pas une adresse réelle');
        $this->assertFalse($points['default_uri'], 'adresse d\'exemple');
        $this->assertFalse($points['sauvegardes']);
        $this->assertFalse($controle->pret());
    }

    public function testValeursDExempleRefusees(): void
    {
        $this->assertFalse(ControleMiseEnService::siretValide('000 000 000 00000'));
        $this->assertFalse(ControleMiseEnService::siretValide('123 456 789'));
        $this->assertTrue(ControleMiseEnService::siretValide('123 456 789 00012'));
        $this->assertFalse(ControleMiseEnService::reel('Perline Cookies SAS (exemple)'));
        $this->assertFalse(ControleMiseEnService::reel('À renseigner (médiateur)'));
        $this->assertFalse(ControleMiseEnService::mailerReel('null://null'));
        $this->assertFalse(ControleMiseEnService::mailerReel('smtp://127.0.0.1:1025'));
        $this->assertTrue(ControleMiseEnService::mailerReel('smtp://u:p@smtp.exemple.invalid:587'));
        $this->assertFalse(ControleMiseEnService::adresseHttps('http://perlinecookies.com'));
        $this->assertFalse(ControleMiseEnService::adresseHttps('https://localhost'));
        $this->assertTrue(ControleMiseEnService::adresseHttps('https://perlinecookies.com'));
    }

    public function testComptesDeDemonstrationDesactivesEnModeReel(): void
    {
        $reel = new VerifieEmailChecker(new IdentiteBoutique(['mode_demo' => false]));
        $reel->checkPreAuth(self::compte(self::PRINCIPAL, ['ROLE_ADMIN'])); // un vrai compte se connecte
        foreach ([GardeDemo::ROLE_ADMIN_DEMO, GardeDemo::ROLE_CLIENT_DEMO] as $role) {
            try {
                $reel->checkPreAuth(self::compte('demo@exemple.invalid', [$role]));
                $this->fail($role.' doit être refusé en mode réel');
            } catch (CustomUserMessageAccountStatusException $e) {
                $this->assertSame(VerifieEmailChecker::MESSAGE_DEMO_DESACTIVE, $e->getMessageKey());
            }
        }
        // En démonstration, les comptes de démonstration se connectent
        (new VerifieEmailChecker(new IdentiteBoutique(['mode_demo' => true])))->checkPreAuth(self::compte('demo@exemple.invalid', [GardeDemo::ROLE_ADMIN_DEMO]));
    }
}
