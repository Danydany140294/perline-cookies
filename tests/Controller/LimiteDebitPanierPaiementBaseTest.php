<?php

namespace App\Tests\Controller;

use App\Entity\Commande;
use App\Entity\Produit;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Plan n° 101 : limitation de débit (RateLimiter, comme la connexion) sur les ajouts au panier (60 par minute et par
 * adresse IP) et sur la création de session de paiement (10 par 15 minutes et par client). Au-delà : 429, rien n'est fait.
 */
class LimiteDebitPanierPaiementBaseTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $marque;
    private string $ip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->marque = 'lim' . bin2hex(random_bytes(4));
        $this->ip = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254); // adresse unique : le compteur est conservé entre deux exécutions
    }

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->getConnection()->executeStatement('DELETE lp FROM ligne_panier lp JOIN produit p ON p.id = lp.produit_id WHERE p.name LIKE ?', [$this->marque . '%']);
        $em->createQuery('DELETE FROM ' . Commande::class . ' c WHERE c.user IN (SELECT u.id FROM ' . User::class . ' u WHERE u.email LIKE :m)')->setParameter('m', $this->marque . '%')->execute();
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :m')->setParameter('m', $this->marque . '%')->execute();
        $em->createQuery('DELETE FROM ' . Produit::class . ' p WHERE p.name LIKE :m')->setParameter('m', $this->marque . '%')->execute();
        parent::tearDown();
    }

    private function jeton(): string
    {
        $this->client->request('GET', '/panier/jeton', [], [], ['REMOTE_ADDR' => $this->ip]);

        return (string) json_decode((string) $this->client->getResponse()->getContent(), true)['token'];
    }

    public function testLes60AjoutsParMinuteSontAcceptesLe61eEstRefuse429(): void
    {
        $this->assertSame(60, (int) static::getContainer()->getParameter('env(PANIER_LIMITE)'), 'limite par défaut : 60 ajouts par minute');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $p = (new Produit())->setName($this->marque . ' Cookie')->setPrix(3.5)->setDescription('Essai')->setImage('essai.png')->setStock(9)->setIsActive(true);
        $em->persist($p);
        $em->flush();
        $jeton = $this->jeton();
        $serveur = ['REMOTE_ADDR' => $this->ip, 'HTTP_X-Requested-With' => 'XMLHttpRequest', 'HTTP_X-CSRF-TOKEN' => $jeton];

        // 60 demandes (acceptées ou refusées pour le stock : 409 au-delà de 9 cookies) : jamais 429
        for ($i = 1; $i <= 60; ++$i) {
            $this->client->request('POST', '/panier/ajouter-produit/' . $p->getId(), ['quantite' => 1], [], $serveur);
            $this->assertNotSame(429, $this->client->getResponse()->getStatusCode(), 'demande n° ' . $i);
        }

        $this->client->request('POST', '/panier/ajouter-produit/' . $p->getId(), ['quantite' => 1], [], $serveur);
        $this->assertResponseStatusCodeSame(429);
        $this->assertResponseHasHeader('Retry-After');
        $this->assertStringContainsString('Trop d\'ajouts', json_decode((string) $this->client->getResponse()->getContent(), true)['message']);

        // Box personnalisée : même compteur
        $this->client->request('POST', '/panier/ajouter-box-personnalisable', [], [], $serveur + ['CONTENT_TYPE' => 'application/json'], (string) json_encode(['cookies' => ['produit_' . $p->getId() => 6], 'taille' => 6]));
        $this->assertResponseStatusCodeSame(429);

        // Une autre adresse IP n'est pas concernée
        $this->client->request('POST', '/panier/ajouter-produit/' . $p->getId(), ['quantite' => 1], [], ['REMOTE_ADDR' => '10.255.255.' . random_int(1, 254)] + $serveur);
        $this->assertNotSame(429, $this->client->getResponse()->getStatusCode());
    }

    public function testLa11eSessionDePaiementEn15MinutesEstRefusee429SansCreerDeCommande(): void
    {
        $this->assertSame(10, (int) static::getContainer()->getParameter('env(PAIEMENT_SESSION_LIMITE)'));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail($this->marque . '@exemple.invalid')->setNom('Essai')->setPrenom('Camille')->setRoles(['ROLE_USER'])->setPassword('!');
        $em->persist($user);
        $em->flush();
        $this->client->loginUser($user);
        $jeton = $this->jeton();
        $envoyer = function () use ($jeton): int {
            // Panier vide : chaque demande s'arrête sur une erreur métier (400/404) après avoir été comptée
            $this->client->request('POST', '/paiement/create-checkout-session', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X-CSRF-TOKEN' => $jeton, 'REMOTE_ADDR' => $this->ip], (string) json_encode(['mode' => 'retrait', 'allergenes_verifies' => true]));

            return $this->client->getResponse()->getStatusCode();
        };

        for ($i = 1; $i <= 10; ++$i) {
            $this->assertNotSame(429, $envoyer(), 'demande n° ' . $i);
        }
        $this->assertSame(429, $envoyer());
        $this->assertResponseHasHeader('Retry-After');
        $this->assertStringContainsString('Trop de tentatives de paiement', json_decode((string) $this->client->getResponse()->getContent(), true)['error']);
        $this->assertSame(0, (int) $em->createQuery('SELECT COUNT(c.id) FROM ' . Commande::class . ' c WHERE c.user = :u')->setParameter('u', $user)->getSingleScalarResult());
    }
}
