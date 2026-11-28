<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Limite des tentatives de connexion (5 par 15 minutes et par adresse IP) : la 6e tentative est refusée AVANT même
 * de vérifier le mot de passe, et une autre adresse IP n'est pas bloquée.
 */
class LoginLimiteTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function tenter(string $ip): string
    {
        $this->client->request('GET', '/login', [], [], ['REMOTE_ADDR' => $ip]);
        $jeton = $this->client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/login', ['email' => 'inconnu-limite@exemple.invalid', 'password' => 'mauvais-mot-de-passe', '_csrf_token' => $jeton], [], ['REMOTE_ADDR' => $ip]);
        $this->client->followRedirect();

        return $this->client->getResponse()->getContent() ?: '';
    }

    public function testLaSixiemeTentativeEstRefuseeEtUneAutreAdresseNeLEstPas(): void
    {
        $this->assertSame(5, (int) static::getContainer()->getParameter('env(LOGIN_LIMITE)'), 'limite par défaut : 5 tentatives');
        $ip = '10.9.' . random_int(0, 255) . '.' . random_int(1, 254);

        for ($i = 1; $i <= 5; ++$i) {
            $this->assertStringNotContainsString('Trop de tentatives', $this->tenter($ip), "tentative $i acceptée (mauvais mot de passe)");
        }
        $this->assertStringContainsString('Trop de tentatives de connexion', $this->tenter($ip), '6e tentative refusée');
        $this->assertStringNotContainsString('Trop de tentatives', $this->tenter('10.8.' . random_int(0, 255) . '.' . random_int(1, 254)), 'une autre adresse IP reste libre');
    }
}
