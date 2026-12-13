<?php

namespace App\Tests\Security;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/** Derrière l'aiguilleur (adresse privée), l'IP réelle et le HTTPS sont repris ; un visiteur d'Internet ne peut pas les usurper. */
final class ProxyDeConfianceTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel(); // le framework applique trusted_proxies et trusted_headers au démarrage
    }

    public function testUneVisiteParLAiguilleurGardeLIpReelleEtLeHttps(): void
    {
        $requete = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '172.18.0.5',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        self::assertSame('203.0.113.7', $requete->getClientIp());
        self::assertTrue($requete->isSecure());
    }

    public function testUnVisiteurDInternetNePeutPasUsurperSonAdresse(): void
    {
        $requete = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '198.51.100.9',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        self::assertSame('198.51.100.9', $requete->getClientIp());
        self::assertFalse($requete->isSecure());
    }
}
