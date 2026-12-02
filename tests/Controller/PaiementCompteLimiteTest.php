<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;

/** Limite de débit de la création de compte au paiement (10 par heure et par IP, 3 par heure et par e-mail). */
class PaiementCompteLimiteTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $ip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->ip = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254);
    }

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :e')->setParameter('e', 'compte-paiement-limite-%@exemple.invalid')->execute();
        parent::tearDown();
    }

    private function jeton(): string
    {
        $c = static::getContainer();
        $session = $c->get('session.factory')->createSession();
        $requete = new Request();
        $requete->setSession($session);
        $c->get('request_stack')->push($requete);
        $jeton = $c->get('security.csrf.token_manager')->getToken('paiement_creer_compte')->getValue();
        $session->save();
        $c->get('request_stack')->pop();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        return $jeton;
    }

    private function poster(string $email, string $motDePasse = 'Perline-Test-2026'): int
    {
        $this->client->restart();
        $donnees = ['nom' => 'Exemple', 'prenom' => 'Camille', 'telephone' => '', 'email' => $email, 'mot_de_passe' => $motDePasse, '_token' => $this->jeton()];
        $this->client->request('POST', '/paiement/creer-compte', [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $this->ip], json_encode($donnees, JSON_THROW_ON_ERROR));

        return $this->client->getResponse()->getStatusCode();
    }

    private function email(): string
    {
        return 'compte-paiement-limite-' . bin2hex(random_bytes(4)) . '@exemple.invalid';
    }

    public function testLaMemeAdresseEmailEstLimiteeATroisTentativesParHeure(): void
    {
        $email = $this->email();
        $this->assertSame(201, $this->poster($email));
        $this->assertSame(422, $this->poster($email)); // doublon : refus de validation, mais la tentative compte
        $this->poster($email);

        $this->assertSame(429, $this->poster($email));
        $this->assertNotEmpty($this->client->getResponse()->headers->get('Retry-After'));
    }

    public function testUneAdresseIpEstLimiteeADixTentativesParHeure(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $this->assertNotSame(429, $this->poster($this->email(), 'court'), 'tentative ' . ($i + 1));
        }

        $this->assertSame(429, $this->poster($this->email()));
        $this->assertSame(0, static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->count(['email' => 'inexistant@exemple.invalid']));
    }

    public function testUneAutreAdresseIpNEstPasBloquee(): void
    {
        for ($i = 0; $i < 11; ++$i) {
            $this->poster($this->email(), 'court');
        }
        $this->ip = '172.' . random_int(16, 31) . '.' . random_int(0, 255) . '.' . random_int(1, 254);

        $this->assertSame(201, $this->poster($this->email()));
    }
}
