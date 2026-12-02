<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;

/** Avec la base de test : création de compte pendant le paiement (compte non confirmé, connecté pour la session, e-mail envoyé). */
class PaiementCompteBaseTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $ip;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->ip = '10.' . random_int(0, 255) . '.' . random_int(0, 255) . '.' . random_int(1, 254); // adresse unique : la limite de debit est conservee entre deux executions
    }

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :e')->setParameter('e', 'compte-paiement-%@exemple.invalid')->execute();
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

    /** @param array<string, mixed> $donnees */
    private function poster(array $donnees, ?string $jeton = null): array
    {
        $donnees += ['nom' => 'Exemple', 'prenom' => 'Camille', 'telephone' => '', 'mot_de_passe' => 'Perline-Test-2026', '_token' => $jeton ?? $this->jeton()];
        $this->client->request('POST', '/paiement/creer-compte', [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $this->ip], json_encode($donnees, JSON_THROW_ON_ERROR));

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    private function email(): string
    {
        return 'compte-paiement-' . bin2hex(random_bytes(4)) . '@exemple.invalid';
    }

    public function testLeCompteEstCreeNonConfirmeConnecteEtUnEmailPart(): void
    {
        $email = $this->email();
        $reponse = $this->poster(['email' => $email]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertStringContainsString($email, $reponse['message']);
        $user = static::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]);
        $this->assertInstanceOf(User::class, $user);
        $this->assertFalse($user->isEmailVerifie());
        $this->assertNull($user->getTelephone());
        $this->assertEmailCount(1);

        $this->client->request('GET', '/user/mon-compte');
        $this->assertResponseIsSuccessful();
    }

    public function testErreursDoublonEtJetonInvalide(): void
    {
        $reponse = $this->poster(['email' => 'pas-un-email-' . bin2hex(random_bytes(3)), 'mot_de_passe' => 'faible']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertArrayHasKey('email', $reponse['errors']);
        $this->assertArrayHasKey('mot_de_passe', $reponse['errors']);

        $email = $this->email();
        $this->poster(['email' => $email]);
        $this->client->getCookieJar()->clear();
        $doublon = $this->poster(['email' => $email]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('Un compte existe déjà', $doublon['errors']['email'][0]);

        $this->client->getCookieJar()->clear();
        $this->poster(['email' => $this->email()], 'jeton-invalide');
        $this->assertResponseStatusCodeSame(403);
    }
}
