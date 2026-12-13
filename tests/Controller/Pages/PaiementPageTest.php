<?php

namespace App\Tests\Controller\Pages;

use App\Entity\Produit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Page de paiement d'un visiteur (création du compte pendant le paiement). */
class PaiementPageTest extends WebTestCase
{
    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name = :n')->setParameter('n', 'Cookie Essai Paiement')->execute();
        parent::tearDown();
    }

    public function testVisiteurPanierVideRenvoyeAuPanier(): void
    {
        $client = static::createClient();
        $client->request('GET', '/paiement');
        $this->assertResponseRedirects('/panier');
    }

    public function testVisiteurAvecPanierVoitLEtapeMesInformations(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $p = (new Produit())->setName('Cookie Essai Paiement')->setPrix(3.5)->setDescription('Essai.')->setImage('essai.jpg')->setStock(9)->setIsActive(true);
        $em->persist($p);
        $em->flush();
        $client->request('GET', '/panier/jeton');
        $jeton = json_decode((string) $client->getResponse()->getContent(), true)['token'];
        $client->request('POST', '/panier/ajouter-produit/' . $p->getId(), ['quantite' => 1], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest', 'HTTP_X-CSRF-TOKEN' => $jeton]);
        $this->assertResponseIsSuccessful();

        $crawler = $client->request('GET', '/paiement');
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('form#formCompte');
        $this->assertCount(1, $form);
        $this->assertSame('/paiement/creer-compte', $form->attr('action'));
        $this->assertNotEmpty($form->attr('data-jeton'));
        foreach (['prenom', 'nom', 'email', 'mot_de_passe', 'telephone'] as $champ) {
            $this->assertCount(1, $form->filter('input[name="' . $champ . '"]'), $champ);
        }
        // Pas de paiement possible avant d'être connecté ; lien de connexion proposé
        $this->assertSelectorNotExists('#checkout-btn');
        $this->assertSelectorExists('form#formConnexion[action="/login"] input[name="_csrf_token"]'); // connexion sur la page
        $this->assertStringNotContainsString('js.stripe.com', (string) $client->getResponse()->getContent());
    }
}
