<?php

namespace App\Tests\Security;

use App\Security\GardeDemo;
use App\Tests\Support\AvecMiseEnService;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page « Mise en service » : réservée à l'administrateur principal (BOUTIQUE_ADMIN_PRINCIPAL), contrôlée côté serveur par
 * un voter. L'administrateur de démonstration (ROLE_ADMIN_DEMO, qui hérite de ROLE_ADMIN), un autre vrai administrateur
 * ou n'importe qui quand la variable est vide : ni lien, ni page (403), ni bouton.
 */
final class MiseEnServiceAccesTest extends WebTestCase
{
    use AvecMiseEnService;

    /** Lien du menu (EasyAdmin écrit l'adresse de la route ou son nom) */
    private const LIEN = 'a[href*="mise-en-service"], a[href*="admin_mise_en_service"]';

    protected function tearDown(): void
    {
        $this->nettoyerMiseEnService();
        parent::tearDown();
    }

    public function testAdministrateurPrincipalVoitLaPageEtLeLien(): void
    {
        $client = static::createClient();
        $principal = $this->creerAdminPrincipal();
        $client->loginUser($principal);

        $crawler = $client->request('GET', '/admin/mise-en-service');
        $this->assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        // (Le menu d'EasyAdmin affiche à chacun son propre identifiant : on vérifie le contenu de la page)
        $contenu = $crawler->filter('#page-mise-en-service')->html();
        $this->assertSelectorExists('#demarrer-apercu');
        $this->assertSelectorExists('#liste-controle [data-point="stripe_cles"]');
        $this->assertSelectorExists('#bouton-bascule');
        $this->assertStringContainsString('private', (string) $client->getResponse()->headers->get('Cache-Control'));

        // Ni l'adresse de l'administrateur principal, ni aucun secret dans la page : seulement des préfixes
        $this->assertStringNotContainsStringIgnoringCase((string) $principal->getEmail(), $contenu);
        foreach (['STRIPE_SECRET_KEY', 'STRIPE_PUBLIC_KEY', 'STRIPE_WEBHOOK_SECRET', 'MAILER_DSN', 'APP_SECRET'] as $variable) {
            $valeur = trim((string) ($_SERVER[$variable] ?? $_ENV[$variable] ?? ''));
            if (\strlen($valeur) >= 12) {
                $this->assertStringNotContainsString($valeur, $html, $variable.' ne doit jamais apparaître');
            }
        }

        $client->request('GET', '/admin');
        $this->assertSelectorExists(self::LIEN);
    }

    public function testAdministrateurDeDemonstrationRefuseMemeAvecSonAdresseDansLaVariable(): void
    {
        $client = static::createClient();
        $demo = $this->creerCompte([GardeDemo::ROLE_ADMIN_DEMO]);
        $this->definirVariable('BOUTIQUE_ADMIN_PRINCIPAL', (string) $demo->getEmail());
        $client->loginUser($demo);

        $client->request('GET', '/admin/mise-en-service');
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/mise-en-service/apercu', ['action' => 'demarrer']);
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/mise-en-service/mode', ['cible' => 'reel', 'mot_de_passe' => self::MOT_DE_PASSE]);
        $this->assertResponseStatusCodeSame(403);

        $client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists(self::LIEN);
    }

    public function testLAdresseDeLAdministrateurPrincipalNApparaitPourPersonneDAutre(): void
    {
        $client = static::createClient();
        $principal = $this->creerAdminPrincipal();
        $adresse = (string) $principal->getEmail();

        foreach (['/', '/produits', '/login'] as $page) {
            $client->request('GET', $page);
            $this->assertStringNotContainsStringIgnoringCase($adresse, (string) $client->getResponse()->getContent(), $page);
        }
        $client->loginUser($this->creerCompte([GardeDemo::ROLE_ADMIN_DEMO]));
        foreach (['/admin', '/admin/parametres'] as $page) {
            $client->request('GET', $page);
            $this->assertStringNotContainsStringIgnoringCase($adresse, (string) $client->getResponse()->getContent(), $page);
        }
    }

    public function testAdministrateurDeDemonstrationRefuseQuandLaVariableEstVide(): void
    {
        $client = static::createClient();
        $this->definirVariable('BOUTIQUE_ADMIN_PRINCIPAL', '');
        $client->loginUser($this->creerCompte([GardeDemo::ROLE_ADMIN_DEMO]));

        $client->request('GET', '/admin/mise-en-service');
        $this->assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin');
        $this->assertSelectorNotExists(self::LIEN);
    }

    public function testUnAutreVraiAdministrateurEstRefuse(): void
    {
        $client = static::createClient();
        $this->creerAdminPrincipal();
        $client->loginUser($this->creerCompte(['ROLE_ADMIN']));

        $client->request('GET', '/admin/mise-en-service');
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/mise-en-service/apercu', ['action' => 'demarrer']);
        $this->assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin');
        $this->assertSelectorNotExists(self::LIEN);
    }

    public function testGestionnaireRefuse(): void
    {
        $client = static::createClient();
        $gestionnaire = $this->creerCompte(['ROLE_GESTIONNAIRE']);
        $this->definirVariable('BOUTIQUE_ADMIN_PRINCIPAL', (string) $gestionnaire->getEmail());
        $client->loginUser($gestionnaire);

        $client->request('GET', '/admin/mise-en-service');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testVariableVidePersonneNAAcces(): void
    {
        $client = static::createClient();
        $admin = $this->creerCompte(['ROLE_ADMIN']);
        $this->definirVariable('BOUTIQUE_ADMIN_PRINCIPAL', '   ');
        $client->loginUser($admin);

        // Un vrai administrateur lit pourquoi personne n'a accès : aucun bouton
        $client->request('GET', '/admin/mise-en-service');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#mise-en-service-fermee');
        $this->assertSelectorTextContains('#mise-en-service-fermee', 'BOUTIQUE_ADMIN_PRINCIPAL');
        $this->assertSelectorNotExists('#demarrer-apercu');
        $this->assertSelectorNotExists('#bouton-bascule');
        $this->assertSelectorNotExists('#liste-controle');

        $client->request('POST', '/admin/mise-en-service/apercu', ['action' => 'demarrer']);
        $this->assertResponseStatusCodeSame(403);
        $client->request('POST', '/admin/mise-en-service/mode', ['cible' => 'reel', 'mot_de_passe' => self::MOT_DE_PASSE]);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testVariableAbsentePersonneNAAcces(): void
    {
        $client = static::createClient();
        $admin = $this->creerCompte(['ROLE_ADMIN']);
        $this->definirVariable('BOUTIQUE_ADMIN_PRINCIPAL', null);
        $client->loginUser($admin);

        $client->request('GET', '/admin/mise-en-service');
        $this->assertSelectorExists('#mise-en-service-fermee');
        $client->request('POST', '/admin/mise-en-service/apercu', ['action' => 'demarrer']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testVisiteurAnonymeRenvoyeVersLaConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/mise-en-service');
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $client->getResponse()->headers->get('Location'));
    }
}
