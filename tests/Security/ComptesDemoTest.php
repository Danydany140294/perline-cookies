<?php

namespace App\Tests\Security;

use App\Demo\PurgeDemo;
use App\Entity\Produit;
use App\Entity\User;
use App\Security\GardeDemo;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Comptes de démonstration du site vitrine : l'administrateur « démo » voit tout mais est arrêté sur les actions
 * sensibles ; aucun compte de démonstration ne change son mot de passe ou son e-mail ; la remise à neuf de la nuit
 * n'efface jamais les comptes de l'équipe. Comptes jetables (@exemple.invalid), supprimés après chaque test.
 */
class ComptesDemoTest extends WebTestCase
{
    private const MOTIF = 'comptes-demo-%@exemple.invalid';
    private const COOKIE = 'Cookie d\'essai (comptes de démonstration)';

    private function cookie(): Produit
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $produit = (new Produit())->setName(self::COOKIE)->setPrix(3.5)->setDescription('Essai.')->setImage('essai.jpg')->setStock(5)->setIsActive(true);
        $em->persist($produit);
        $em->flush();

        return $produit;
    }

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :e')->setParameter('e', self::MOTIF)->execute();
        $em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name = :n')->setParameter('n', self::COOKIE)->execute();
        parent::tearDown();
    }

    private function compte(array $roles): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $compte = (new User())->setEmail(str_replace('%', bin2hex(random_bytes(4)), self::MOTIF))->setNom('Démo')->setPrenom('Test')
            ->setRoles($roles)->setPassword('x')->setEmailVerifie(true);
        $em->persist($compte);
        $em->flush();

        return $compte;
    }

    private function adminDemo(): KernelBrowser
    {
        $client = static::createClient();
        $client->loginUser($this->compte([GardeDemo::ROLE_ADMIN_DEMO]));

        return $client;
    }

    private function assertRefuseAvecMessage(KernelBrowser $client): void
    {
        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertStringContainsString(GardeDemo::MESSAGE, (string) $client->getResponse()->getContent());
    }

    /** @return iterable<string, array{string, string, bool, bool}> */
    public static function regles(): iterable
    {
        yield 'paramètres : consulter' => ['admin_parametres', 'GET', true, false];
        yield 'paramètres : enregistrer' => ['admin_parametres', 'POST', true, true];
        yield 'utilisateur : modifier' => ['admin_dashboard_user_edit', 'POST', true, true];
        yield 'utilisateur : basculer un interrupteur' => ['admin_dashboard_user_edit', 'PATCH', true, true];
        yield 'utilisateur : consulter' => ['admin_dashboard_user_detail', 'GET', true, false];
        yield 'cookie : supprimer' => ['admin_dashboard_produit_delete', 'POST', true, true];
        yield 'commandes : suppression groupée' => ['admin_dashboard_commande_batch_delete', 'POST', true, true];
        yield 'cookie : modifier (stock, prix)' => ['admin_dashboard_produit_edit', 'POST', true, false];
        yield 'commande : changer le statut' => ['admin_dashboard_commande_edit', 'POST', true, false];
        yield 'admin mobile : stock' => ['admin_mobile_stock', 'POST', true, false];
        yield 'tuiles : modifier' => ['admin_dashboard_tuile_accueil_edit', 'POST', true, false];
        yield 'FAQ : ajouter' => ['admin_dashboard_faq_entree_new', 'POST', true, false];
        yield 'mot de passe (admin démo)' => ['app_compte_mot_de_passe', 'POST', true, true];
        yield 'mot de passe (client démo)' => ['app_compte_mot_de_passe', 'POST', false, true];
        yield 'e-mail (client démo)' => ['app_compte_email', 'POST', false, true];
        yield 'suppression du compte (client démo)' => ['app_compte_donnees', 'POST', false, true];
        yield 'mot de passe : formulaire (client démo)' => ['app_compte_mot_de_passe', 'GET', false, false];
        yield 'client démo : rien dans l\'administration n\'est autorisé par cette règle' => ['admin_dashboard_produit_delete', 'POST', false, false];
    }

    /** @dataProvider regles */
    public function testRegles(string $route, string $methode, bool $adminDemo, bool $interdit): void
    {
        $this->assertSame($interdit, GardeDemo::estInterdit($route, $methode, $adminDemo));
    }

    public function testLAdminDemoVoitToutLAdministration(): void
    {
        $client = $this->adminDemo();
        foreach (['/admin', '/admin/parametres', '/admin/commande', '/admin/produit', '/admin/box', '/admin/tuile-accueil', '/admin/faq-entree', '/admin/user', '/admin/mobile'] as $url) {
            $client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
        }
    }

    public function testLAdminDemoNeModifiePasLesParametres(): void
    {
        $client = $this->adminDemo();
        $client->request('POST', '/admin/parametres', ['parametres' => ['boutique.nom_marque' => 'Piratée']]);
        $this->assertRefuseAvecMessage($client);
    }

    public function testLAdminDemoNeSupprimeRien(): void
    {
        $client = $this->adminDemo();
        $produit = $this->cookie();
        $client->request('POST', '/admin/produit/' . $produit->getId() . '/delete', [], [], ['HTTP_REFERER' => 'http://localhost/admin/produit']);
        $this->assertRefuseAvecMessage($client);
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->assertNotNull(static::getContainer()->get(EntityManagerInterface::class)->find(Produit::class, $produit->getId()));
    }

    public function testLAdminDemoNeModifiePasLesUtilisateurs(): void
    {
        $client = $this->adminDemo();
        $autre = $this->compte(['ROLE_USER']);
        $client->request('POST', '/admin/user/' . $autre->getId() . '/edit', ['User' => ['roles' => ['ROLE_ADMIN']]]);
        $this->assertRefuseAvecMessage($client);
    }

    public function testUnAppelEnArrierePlanRecoitLeMessageEnJson(): void
    {
        $client = $this->adminDemo();
        $client->request('POST', '/admin/parametres', [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(GardeDemo::MESSAGE, json_decode((string) $client->getResponse()->getContent(), true)['message'] ?? null);
    }

    public function testLeClientDemoGardeSonMotDePasseEtSonEmail(): void
    {
        $client = static::createClient();
        $client->loginUser($this->compte([GardeDemo::ROLE_CLIENT_DEMO]));
        foreach (['/compte/mot-de-passe', '/compte/email', '/compte/mes-donnees'] as $url) {
            $client->request('POST', $url, ['_token' => 'x'], [], ['HTTP_REFERER' => 'http://localhost/user/mon-compte']);
            $this->assertRefuseAvecMessage($client);
        }
        // Le reste du compte fonctionne normalement
        $client->request('GET', '/user/mon-compte');
        $this->assertResponseIsSuccessful();
    }

    public function testUnVraiAdministrateurNEstPasConcerne(): void
    {
        $client = static::createClient();
        $client->loginUser($this->compte(['ROLE_ADMIN']));
        $client->request('POST', '/admin/parametres', []);
        $this->assertStringNotContainsString(GardeDemo::MESSAGE, (string) $client->getResponse()->getContent());
        if ($client->getResponse()->isRedirect()) {
            $client->followRedirect();
            $this->assertStringNotContainsString(GardeDemo::MESSAGE, (string) $client->getResponse()->getContent());
        }
    }

    public function testLaRemiseANeufNEffaceJamaisLesComptesDeLEquipe(): void
    {
        static::bootKernel();
        $base = static::getContainer()->get(Connection::class);
        $vraiAdmin = $this->compte(['ROLE_ADMIN']);
        $gestionnaire = $this->compte(['ROLE_GESTIONNAIRE']);
        $adminDemo = $this->compte([GardeDemo::ROLE_ADMIN_DEMO]);
        $clientDemo = $this->compte([GardeDemo::ROLE_CLIENT_DEMO]);
        $visiteur = $this->compte(['ROLE_USER']);
        $produit = $this->cookie();

        $purge = static::getContainer()->get(PurgeDemo::class);
        $equipe = $purge->equipe();
        $this->assertArrayHasKey($vraiAdmin->getId(), $equipe);
        $this->assertArrayHasKey($gestionnaire->getId(), $equipe);
        $this->assertArrayNotHasKey($adminDemo->getId(), $equipe);

        // Dans une transaction annulée à la fin : la base de test retrouve ses données.
        $base->beginTransaction();
        try {
            $resume = $purge->purgerBase();
            $restants = array_map('intval', $base->fetchFirstColumn('SELECT id FROM `user`'));
            $this->assertContains($vraiAdmin->getId(), $restants, 'le vrai compte administrateur est gardé');
            $this->assertContains($gestionnaire->getId(), $restants);
            $this->assertNotContains($adminDemo->getId(), $restants);
            $this->assertNotContains($clientDemo->getId(), $restants);
            $this->assertNotContains($visiteur->getId(), $restants);
            $this->assertSame(0, (int) $base->fetchOne('SELECT COUNT(*) FROM produit'));
            $this->assertSame(0, (int) $base->fetchOne('SELECT COUNT(*) FROM commande'));
            $this->assertGreaterThanOrEqual(2, $resume['equipe']);
        } finally {
            $base->rollBack();
        }
        $this->assertSame(1, (int) $base->fetchOne('SELECT COUNT(*) FROM produit WHERE id = ?', [$produit->getId()]), 'retour arrière : la base de test est intacte');
        $this->assertSame(1, (int) $base->fetchOne('SELECT COUNT(*) FROM `user` WHERE id = ?', [$visiteur->getId()]));
    }

    public function testLaRemiseANeufNeFaitRienHorsDemonstration(): void
    {
        $avant = $_SERVER['BOUTIQUE_MODE_DEMO'] ?? null;
        $_SERVER['BOUTIQUE_MODE_DEMO'] = '0';
        try {
            $produit = $this->cookie();
            $application = new \Symfony\Bundle\FrameworkBundle\Console\Application(static::bootKernel());
            $testeur = new \Symfony\Component\Console\Tester\CommandTester($application->find('app:demo:reinitialiser'));
            $testeur->execute([]);
            $testeur->assertCommandIsSuccessful();
            $this->assertStringContainsString('rien à faire', $testeur->getDisplay());
            $this->assertSame(1, (int) static::getContainer()->get(Connection::class)->fetchOne('SELECT COUNT(*) FROM produit WHERE id = ?', [$produit->getId()]));
        } finally {
            if ($avant === null) {
                unset($_SERVER['BOUTIQUE_MODE_DEMO']);
            } else {
                $_SERVER['BOUTIQUE_MODE_DEMO'] = $avant;
            }
        }
    }
}
