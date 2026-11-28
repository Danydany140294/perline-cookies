<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Sécurité, avec la base de test (environnement hors « dev ») : ni lien de réinitialisation ni lien de confirmation à l'écran. */
class LiensSecretsBaseTest extends WebTestCase
{
    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->getConnection()->executeStatement("DELETE r FROM reset_password_request r JOIN user u ON u.id = r.user_id WHERE u.email LIKE 'liens-%@exemple.invalid'");
        $em->createQuery('DELETE FROM ' . User::class . ' u WHERE u.email LIKE :e')->setParameter('e', 'liens-%@exemple.invalid')->execute();
        parent::tearDown();
    }

    public function testLaDemandeDeReinitialisationNAfficheAucunLien(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $email = 'liens-' . bin2hex(random_bytes(4)) . '@exemple.invalid';
        $user = (new User())->setEmail($email)->setNom('Exemple')->setPrenom('Camille')->setRoles(['ROLE_USER'])->setPassword('x');
        $em->persist($user);
        $em->flush();

        $crawler = $client->request('GET', '/reset-password');
        $formulaire = $crawler->filter('.connexion form')->form(); // le premier formulaire de la page est la recherche de la barre
        $formulaire['reset_password_request_form[email]'] = $email;
        $client->submit($formulaire);
        $this->assertEmailCount(1);
        $client->followRedirect();

        $page = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('Email envoyé', $page);
        $this->assertDoesNotMatchRegularExpression('#/reset-password/reset/[A-Za-z0-9]{10,}#', $page);
        $this->assertStringNotContainsString('dev uniquement', $page);
    }

    public function testLInscriptionNAfficheAucunLienDeConfirmation(): void
    {
        $client = static::createClient();
        $email = 'liens-' . bin2hex(random_bytes(4)) . '@exemple.invalid';

        $crawler = $client->request('GET', '/register');
        $formulaire = $crawler->filter('.connexion form')->form(); // le premier formulaire de la page est la recherche de la barre
        $nom = $formulaire->getName();
        $formulaire[$nom . '[Nom]'] = 'Exemple';
        $formulaire[$nom . '[Prenom]'] = 'Camille';
        $formulaire[$nom . '[email]'] = $email;
        $formulaire[$nom . '[plainPassword]'] = 'Perline-Test-2026';
        if (isset($formulaire[$nom . '[agreeTerms]'])) {
            $formulaire[$nom . '[agreeTerms]'] = '1';
        }
        $client->submit($formulaire);
        $this->assertResponseRedirects();
        $this->assertEmailCount(1);
        $client->followRedirect();

        $page = (string) $client->getResponse()->getContent();
        $this->assertDoesNotMatchRegularExpression('#/verification-email\?[^"\']*signature#', $page);
        $this->assertStringNotContainsString('signature=', $page);
    }
}
