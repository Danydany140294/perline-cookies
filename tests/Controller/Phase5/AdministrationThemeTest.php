<?php

namespace App\Tests\Controller\Phase5;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Phase 5 : administration « sauge sur ardoise », clair / sombre (choix du système par défaut). Compte de test jetable. */
class AdministrationThemeTest extends WebTestCase
{
    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :e')->setParameter('e', 'theme-admin-%@exemple.invalid')->execute();
        parent::tearDown();
    }

    public function testThemeChargeSurLAdministration(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = (new User())->setEmail('theme-admin-' . bin2hex(random_bytes(4)) . '@exemple.invalid')->setNom('Test')->setPrenom('Admin')->setRoles(['ROLE_ADMIN'])->setPassword('x');
        $em->persist($admin);
        $em->flush();
        $client->loginUser($admin);

        foreach (['/admin', '/admin/parametres'] as $url) {
            $client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
            $html = (string) $client->getResponse()->getContent();
            $this->assertStringContainsString('css/admin/perline-admin.css', $html, $url);
            // Aucune feuille de la boutique dans l'administration (identité distincte)
            $this->assertStringNotContainsString('css/site/', $html, $url);
        }
        $css = (string) file_get_contents(\dirname(__DIR__, 3) . '/public/css/admin/perline-admin.css');
        $this->assertStringContainsString('.ea-dark-scheme', $css);
        $this->assertStringNotContainsString('#5A1E3A', $css); // pas la couleur de la boutique
    }
}
