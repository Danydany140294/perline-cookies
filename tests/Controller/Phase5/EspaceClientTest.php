<?php

namespace App\Tests\Controller\Phase5;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Phase 5 : espace client (onglets en grille 2 × 2 sur mobile, mêmes fonctions qu'avant). */
class EspaceClientTest extends WebTestCase
{
    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :e')->setParameter('e', 'espace-%@exemple.invalid')->execute();
        parent::tearDown();
    }

    public function testOngletsEtFonctions(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail('espace-' . bin2hex(random_bytes(4)) . '@exemple.invalid')->setNom('Exemple')->setPrenom('Camille')->setRoles(['ROLE_USER'])->setPassword('x');
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/user/mon-compte');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.compte__bonjour', 'Bonjour Camille');
        // Quatre onglets reliés à leur panneau, grille 2 × 2 sur mobile (choix de Dany)
        $this->assertSame('grille', $crawler->filter('#compte')->attr('data-onglets'));
        $onglets = $crawler->filter('[role="tab"][data-tab]');
        $this->assertCount(4, $onglets);
        $onglets->each(function ($o): void {
            $this->assertCount(1, $o->filter('svg'));
            $this->assertSelectorExists('#' . $o->attr('aria-controls') . '[role="tabpanel"]');
        });
        // Fonctions conservées : informations modifiables, sécurité, adresses (formulaire réel), déconnexion protégée
        foreach (['#btn-modifier', '#edit-prenom', '#lien-mot-de-passe', '#lien-email', '#lien-donnees', '#tab-adresses form[name="adresse"]', '#input-avatar'] as $s) {
            $this->assertSelectorExists($s);
        }
        $this->assertMatchesRegularExpression('#/logout\?_csrf_token=#', (string) $crawler->filter('.compte__quitter')->attr('href'));
        // Options désactivées par défaut : ni favoris ni fidélité
        $this->assertSelectorNotExists('.favorites-section');
        $this->assertSelectorNotExists('.info-loyalty-card');
        $this->assertStringNotContainsString('tailwind.css', (string) $client->getResponse()->getContent());
    }
}
