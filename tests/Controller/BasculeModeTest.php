<?php

namespace App\Tests\Controller;

use App\Entity\Produit;
use App\Security\GardeDemo;
use App\Service\BasculeMode;
use App\Service\ControleMiseEnService;
use App\Service\IdentiteBoutique;
use App\Service\ParametresBoutique;
use App\Tests\Support\AvecMiseEnService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Bascule « Démonstration / Boutique réelle » : refusée si un point de la liste manque, sans jeton CSRF, sans le bon mot
 * de passe ; journalisée et signalée par e-mail ; en mode réel, plus de bandeau ni de non-indexation, comptes de
 * démonstration désactivés, remise à neuf refusée. Par défaut, rien ne change : le site reste en démonstration.
 */
final class BasculeModeTest extends WebTestCase
{
    use AvecMiseEnService;

    private const NUMERO = 'PER-ESSAI-MISE-EN-SERVICE';
    private const COOKIE = 'Cookie d\'essai (mise en service)';

    protected function tearDown(): void
    {
        $cnx = static::getContainer()->get(Connection::class);
        $cnx->executeStatement('DELETE FROM commande WHERE numero_commande = ?', [self::NUMERO]);
        $cnx->executeStatement('DELETE FROM produit WHERE name = ?', [self::COOKIE]);
        $this->nettoyerMiseEnService();
        parent::tearDown();
    }

    /** Liste de contrôle toute verte (sans écrire de vraie adresse ni de vraie clé dans les tests). */
    private function listeVerte(KernelBrowser $client): void
    {
        $client->disableReboot();
        $controle = $this->createMock(ControleMiseEnService::class);
        $controle->method('pret')->willReturn(true);
        $controle->method('points')->willReturn([['cle' => 'stripe_cles', 'groupe' => 'paiement', 'libelle' => 'Clés Stripe live', 'ok' => true, 'etat' => 'clé publique : pk_live · clé secrète : sk_live', 'a_faire' => '']]);
        static::getContainer()->set(ControleMiseEnService::class, $controle);
    }

    private function principalConnecte(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser($this->creerAdminPrincipal());

        return $client;
    }

    private function basculer(KernelBrowser $client, string $motDePasse = self::MOT_DE_PASSE, bool $confirmer = false): void
    {
        $crawler = $client->request('GET', '/admin/mise-en-service');
        $formulaire = $crawler->filter('#formulaire-bascule')->form();
        $valeurs = ['mot_de_passe' => $motDePasse];
        if ($confirmer) {
            $formulaire['confirmer_commandes']->tick();
        }
        $client->submit($formulaire, $valeurs);
    }

    private function modeEnBase(): ?bool
    {
        $valeur = static::getContainer()->get(Connection::class)->fetchOne("SELECT valeur FROM parametre_boutique WHERE cle = 'boutique.mode_demo'");

        return false === $valeur ? null : (bool) json_decode((string) $valeur, true);
    }

    /** Mode réel écrit directement en base (comme après une bascule), ouverture il y a une heure. */
    private function poserModeReel(): void
    {
        static::getContainer()->get(ParametresBoutique::class)->definirModeDemo(false, new \DateTimeImmutable('-1 hour'));
    }

    public function testParDefautLeSiteResteEnDemonstration(): void
    {
        $client = static::createClient();
        $this->assertTrue(static::getContainer()->get(IdentiteBoutique::class)->modeDemo());
        $this->assertNull($this->modeEnBase());
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
        $this->assertSame('noindex, nofollow', $client->getResponse()->headers->get('X-Robots-Tag'));

        // Le mode n'est plus dans l'écran des paramètres : on ne peut pas le changer par là
        $this->assertFalse(ParametresBoutique::dansFormulaire('boutique.mode_demo'));
        $client->loginUser($this->creerCompte(['ROLE_ADMIN']));
        $client->request('GET', '/admin/parametres');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('[name="parametres_boutique[boutique__mode_demo]"]');
    }

    public function testEnregistrerLesParametresNeChangeJamaisLeMode(): void
    {
        static::createClient();
        $p = static::getContainer()->get(ParametresBoutique::class);
        $p->enregistrer(['boutique.mode_demo' => false, 'boutique.mode_reel_depuis' => '2026-01-01'], 'essai', static::getContainer()->get(\App\Service\JournalAdminService::class));
        $this->assertNull($this->modeEnBase());
    }

    public function testRefuseeSiUnPointManque(): void
    {
        $client = $this->principalConnecte();
        $crawler = $client->request('GET', '/admin/mise-en-service');
        // En test, les clés Stripe sont des clés de test : bouton grisé, mot de passe désactivé
        $this->assertSelectorExists('#liste-controle [data-point="stripe_cles"][data-ok="0"]');
        $this->assertSelectorExists('#bouton-bascule[disabled]');
        $this->assertSelectorExists('#bascule-impossible');

        // Le serveur revérifie, même si le formulaire est envoyé à la main
        $client->request('POST', '/admin/mise-en-service/mode', [
            '_token' => $crawler->filter('#formulaire-bascule input[name="_token"]')->attr('value'),
            'cible' => 'reel', 'mot_de_passe' => self::MOT_DE_PASSE,
        ]);
        $this->assertResponseRedirects('/admin/mise-en-service');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'Passage refusé');
        $this->assertNull($this->modeEnBase());
        $this->assertSame(0, $this->compter("SELECT COUNT(*) FROM journal_admin WHERE action = 'mise_en_service'"));
    }

    public function testRefuseeSansJetonCsrf(): void
    {
        $client = $this->principalConnecte();
        $this->listeVerte($client);
        $client->request('POST', '/admin/mise-en-service/mode', ['_token' => 'faux', 'cible' => 'reel', 'mot_de_passe' => self::MOT_DE_PASSE]);
        $this->assertResponseRedirects('/admin/mise-en-service');
        $this->assertNull($this->modeEnBase());
        $client->request('POST', '/admin/mise-en-service/mode', ['cible' => 'reel', 'mot_de_passe' => self::MOT_DE_PASSE]);
        $this->assertNull($this->modeEnBase());
    }

    public function testRefuseeSansLeBonMotDePasse(): void
    {
        $client = $this->principalConnecte();
        $this->listeVerte($client);
        $this->basculer($client, '');
        $this->assertNull($this->modeEnBase());
        $this->basculer($client, 'mauvais-mot-de-passe');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'Mot de passe incorrect');
        $this->assertNull($this->modeEnBase());
        $this->assertSame(0, $this->compter("SELECT COUNT(*) FROM journal_admin WHERE action = 'mise_en_service'"));
    }

    public function testLimiteDeTentatives(): void
    {
        $client = $this->principalConnecte();
        $this->listeVerte($client);
        for ($i = 0; $i < 5; ++$i) {
            $this->basculer($client, 'mauvais-'.$i);
        }
        // Sixième tentative, même avec le bon mot de passe : refusée
        $this->basculer($client);
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'Trop de tentatives');
        $this->assertNull($this->modeEnBase());
    }

    public function testBasculeVersLaBoutiqueReelle(): void
    {
        $client = $this->principalConnecte();
        $this->listeVerte($client);
        $this->basculer($client);
        $this->assertResponseRedirects('/admin/mise-en-service');
        $this->assertFalse($this->modeEnBase());

        // Journalisée (qui, quand, IP) sans l'adresse de l'administrateur principal ; alerte envoyée
        $ligne = static::getContainer()->get(Connection::class)->fetchAssociative("SELECT auteur, apres, date_action FROM journal_admin WHERE action = 'mise_en_service'");
        $this->assertSame(BasculeMode::AUTEUR, $ligne['auteur']);
        $this->assertSame('127.0.0.1', json_decode((string) $ligne['apres'], true)['ip']);
        $this->assertNotEmpty($ligne['date_action']);
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertNotNull($email);
        $this->assertStringContainsString('Passage en boutique réelle', (string) $email->getSubject());

        // Nouvelle requête (noyau neuf, vraie liste de contrôle) : plus de bandeau, indexation autorisée
        $client->enableReboot();
        $client->request('GET', '/');
        $this->assertSelectorNotExists('.bandeau-demo');
        // (en test, Symfony ajoute lui-même « noindex » car le débogage est actif : on vérifie l'en-tête du mode démo)
        $this->assertNotSame('noindex, nofollow', $client->getResponse()->headers->get('X-Robots-Tag'));
        $client->request('GET', '/robots.txt');
        $robots = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('Sitemap:', $robots);
        $this->assertStringNotContainsString("Disallow: /\n", $robots);
        $client->request('GET', '/admin/mise-en-service');
        $this->assertSelectorTextContains('#mode-actuel', 'Boutique réelle');
        $this->assertSelectorNotExists('#demarrer-apercu');
        $this->assertSelectorTextContains('#bouton-bascule', 'Revenir en démonstration');
    }

    public function testRetourEnDemonstrationAvecCommandesReellesDemandeUneConfirmation(): void
    {
        $client = static::createClient();
        $principal = $this->creerAdminPrincipal();
        $this->poserModeReel();
        static::getContainer()->get(Connection::class)->executeStatement(
            "INSERT INTO commande (numero_commande, date_commande, statut, total_ttc) VALUES (?, ?, 'payee', 25.5)", [self::NUMERO, (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
        $client->loginUser($principal);
        $client->getKernel()->shutdown(); // la première requête lira le mode réel posé ci-dessus (noyau neuf)

        $crawler = $client->request('GET', '/admin/mise-en-service');
        $this->assertSelectorTextContains('#avertissement-commandes', '1 commande(s) réelle(s)');
        // Sans la case cochée (formulaire envoyé à la main) : refus
        $client->request('POST', '/admin/mise-en-service/mode', [
            '_token' => $crawler->filter('#formulaire-bascule input[name="_token"]')->attr('value'),
            'cible' => 'demo', 'mot_de_passe' => self::MOT_DE_PASSE,
        ]);
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-danger', 'commande(s) réelle(s)');
        $this->assertFalse($this->modeEnBase());

        // Avec la confirmation explicite : retour en démonstration (la surcharge disparaît, la valeur par défaut revient)
        $this->basculer($client, self::MOT_DE_PASSE, true);
        $this->assertNull($this->modeEnBase());
        $ligne = static::getContainer()->get(Connection::class)->fetchAssociative("SELECT apres FROM journal_admin WHERE action = 'mise_en_service'");
        $this->assertSame(1, json_decode((string) $ligne['apres'], true)['commandes_reelles']);
        $client->request('GET', '/');
        $this->assertSelectorExists('.bandeau-demo');
    }

    public function testRemiseANeufEtComptesDeDemonstrationRefusesEnModeReel(): void
    {
        static::createClient();
        $this->definirVariable('BOUTIQUE_MODE_DEMO', '1'); // la variable du serveur reste à 1 : c'est la base qui décide
        $this->poserModeReel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $produit = (new Produit())->setName(self::COOKIE)->setPrix(3.5)->setDescription('Essai.')->setImage('essai.jpg')->setStock(5)->setIsActive(true);
        $em->persist($produit);
        $em->flush();

        static::ensureKernelShutdown();
        $application = new Application(static::bootKernel());
        $remise = new CommandTester($application->find('app:demo:reinitialiser'));
        $remise->execute([]);
        $this->assertStringContainsString('Refusé', $remise->getDisplay());
        $this->assertSame(1, $this->compter("SELECT COUNT(*) FROM produit WHERE name = 'Cookie d''essai (mise en service)'"), 'une vraie boutique n\'est jamais effacée');

        $comptes = new CommandTester($application->find('app:demo:comptes'));
        $this->assertSame(1, $comptes->execute([]));
        $this->assertStringContainsString('Refusé', $comptes->getDisplay());
    }

    public function testComptesDeDemonstrationDesactivesEnModeReel(): void
    {
        $client = static::createClient();
        $this->poserModeReel();
        $demo = $this->creerCompte([GardeDemo::ROLE_ADMIN_DEMO]);

        // Une session encore ouverte est fermée à la première requête
        $client->loginUser($demo);
        $client->getKernel()->shutdown(); // noyau neuf : il lit le mode réel posé ci-dessus
        $client->request('GET', '/admin');
        $this->assertResponseRedirects();
        $this->assertStringNotContainsString('/admin', (string) $client->getResponse()->headers->get('Location'));
        $client->request('GET', '/admin');
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $client->getResponse()->headers->get('Location'));

        // Et la connexion est refusée (le compte reste en base)
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->filter('form[method="post"]')->form(), ['email' => $demo->getEmail(), 'password' => self::MOT_DE_PASSE]);
        $client->followRedirect();
        $this->assertStringContainsString('compte de démonstration est désactivé', (string) $client->getResponse()->getContent());
        $this->assertSame(1, $this->compter("SELECT COUNT(*) FROM user WHERE email = '".$demo->getEmail()."'"));
    }
}
