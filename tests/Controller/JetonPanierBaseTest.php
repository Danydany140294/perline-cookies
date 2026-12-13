<?php

namespace App\Tests\Controller;

use App\Entity\Commande;
use App\Entity\Produit;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Plan n° 98 : jeton anti-CSRF sur les actions du panier et du paiement. Sans jeton (ou avec un faux), refus 403
 * et rien ne change ; avec le jeton de /panier/jeton, l'action passe. Les pages publiques n'ouvrent pas de session.
 */
class JetonPanierBaseTest extends WebTestCase
{
    private const XHR = ['HTTP_X-Requested-With' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json'];

    private KernelBrowser $client;
    private string $marque;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->marque = 'jet' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->getConnection()->executeStatement('DELETE lp FROM ligne_panier lp JOIN produit p ON p.id = lp.produit_id WHERE p.name LIKE ?', [$this->marque . '%']);
        $em->getConnection()->executeStatement('DELETE pa FROM panier pa JOIN user u ON u.id = pa.user_id WHERE u.email LIKE ?', [$this->marque . '%']);
        $em->createQuery('DELETE FROM ' . Commande::class . ' c WHERE c.user IN (SELECT u.id FROM ' . User::class . ' u WHERE u.email LIKE :m)')->setParameter('m', $this->marque . '%')->execute();
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :m')->setParameter('m', $this->marque . '%')->execute();
        $em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name LIKE :m')->setParameter('m', $this->marque . '%')->execute();
        parent::tearDown();
    }

    private function produit(): Produit
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $p = (new Produit())->setName($this->marque . ' Cookie')->setPrix(3.5)->setDescription('Essai')->setImage('essai.png')->setStock(9)->setIsActive(true);
        $em->persist($p);
        $em->flush();

        return $p;
    }

    private function jeton(): string
    {
        $this->client->request('GET', '/panier/jeton');

        return (string) json_decode((string) $this->client->getResponse()->getContent(), true)['token'];
    }

    private function nombreArticles(): int
    {
        $this->client->request('GET', '/panier/api');

        return (int) (json_decode((string) $this->client->getResponse()->getContent(), true)['nombre_articles'] ?? 0);
    }

    /** @return array{0: string, 1: string, 2: string} [chemin, type de corps, corps] des POST JSON protégés */
    private function actionsJson(Produit $p): array
    {
        return [
            ['/panier/ajouter-produit/' . $p->getId(), 'form', ''],
            ['/panier/ajouter-box-personnalisable', 'json', (string) json_encode(['cookies' => ['produit_' . $p->getId() => 6], 'taille' => 6])],
            ['/panier/update-quantity', 'json', (string) json_encode(['id' => 1, 'type' => 'Cookie', 'change' => 1])],
            ['/panier/remove', 'json', (string) json_encode(['id' => 1, 'type' => 'Cookie'])],
            ['/paiement/create-checkout-session', 'json', (string) json_encode(['mode' => 'retrait', 'allergenes_verifies' => true])],
            ['/paiement/choisir-adresse', 'json', (string) json_encode(['adresse_id' => 1])],
        ];
    }

    public function testSansJetonOuAvecUnFauxJetonToutEstRefuse403EtRienNeChange(): void
    {
        $p = $this->produit();

        foreach ([null, 'faux-jeton'] as $jeton) {
            foreach ($this->actionsJson($p) as [$chemin, $type, $corps]) {
                $serveur = self::XHR + ($jeton !== null ? ['HTTP_X-CSRF-TOKEN' => $jeton] : []);
                if ($type === 'json') {
                    $this->client->request('POST', $chemin, [], [], $serveur + ['CONTENT_TYPE' => 'application/json'], $corps);
                } else {
                    $this->client->request('POST', $chemin, ['quantite' => 1], [], $serveur);
                }
                $this->assertResponseStatusCodeSame(403, $chemin . ' (' . ($jeton ?? 'sans jeton') . ')');
                $this->assertStringContainsString('session a expiré', (string) json_decode((string) $this->client->getResponse()->getContent(), true)['message']);
            }
        }

        // Formulaire classique « Vider le panier » sans jeton : page 403
        $this->client->request('POST', '/panier/vider', ['_token' => 'faux']);
        $this->assertResponseStatusCodeSame(403);

        $this->assertSame(0, $this->nombreArticles(), 'Aucun article ajouté');
    }

    public function testAvecLeJetonLesActionsPassent(): void
    {
        $p = $this->produit();
        $jeton = $this->jeton();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        // En-tête (JavaScript)
        $this->client->request('POST', '/panier/ajouter-produit/' . $p->getId(), ['quantite' => 2], [], self::XHR + ['HTTP_X-CSRF-TOKEN' => $jeton]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(2, $this->nombreArticles());

        // Champ _token (formulaire « Vider le panier » de la page panier)
        $crawler = $this->client->request('GET', '/panier');
        $champ = $crawler->filter('form[action="/panier/vider"] input[name="_token"]');
        $this->assertCount(1, $champ);
        $this->client->request('POST', '/panier/vider', ['_token' => $champ->attr('value')]);
        $this->assertResponseRedirects('/panier');
        $this->assertSame(0, $this->nombreArticles());
    }

    public function testPaiementAvecJetonPasseLeControleEtContinueSesVerifications(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail($this->marque . '@exemple.invalid')->setNom('Essai')->setPrenom('Camille')->setRoles(['ROLE_USER'])->setPassword('!');
        $em->persist($user);
        $em->flush();
        $this->client->loginUser($user);
        $jeton = $this->jeton();

        // Jeton valide : la création de session va plus loin et refuse pour une raison métier (case allergènes)
        $this->client->request('POST', '/paiement/create-checkout-session', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X-CSRF-TOKEN' => $jeton], (string) json_encode(['mode' => 'retrait']));
        $this->assertResponseStatusCodeSame(400);
        $this->client->request('POST', '/paiement/choisir-adresse', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X-CSRF-TOKEN' => $jeton], (string) json_encode(['adresse_id' => 0]));
        $this->assertResponseStatusCodeSame(400);
    }

    public function testLesPagesPubliquesNOuvrentPasDeSession(): void
    {
        foreach (['/', '/produits'] as $page) {
            $this->client->request('GET', $page);
            $this->assertResponseIsSuccessful();
            $this->assertSame([], array_filter($this->client->getResponse()->headers->getCookies(), static fn ($c): bool => str_ends_with($c->getName(), 'SESSID')), $page . ' ne doit pas ouvrir de session');
        }

        // Témoin : demander le jeton, lui, ouvre la session (cookie MOCKSESSID dans les tests, PHPSESSID en vrai)
        $this->client->request('GET', '/panier/jeton');
        $this->assertNotSame([], array_filter($this->client->getResponse()->headers->getCookies(), static fn ($c): bool => str_ends_with($c->getName(), 'SESSID')));
    }
}
