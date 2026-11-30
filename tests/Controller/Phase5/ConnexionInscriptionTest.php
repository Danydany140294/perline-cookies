<?php

namespace App\Tests\Controller\Phase5;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Phase 5 : connexion, inscription, mot de passe oublié (cartes centrées dans la barre et le pied du site). */
class ConnexionInscriptionTest extends WebTestCase
{
    public function testConnexion(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/login');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('header#entete'); // dans la barre du site (plus de page à part)
        $form = $crawler->filter('.connexion form[action="/login"]');
        foreach (['email', 'password', '_csrf_token'] as $nom) {
            $this->assertCount(1, $form->filter('[name="' . $nom . '"]'), $nom);
        }
        $this->assertSame('current-password', $form->filter('#password')->attr('autocomplete'));
        foreach (['/reset-password', '/register'] as $lien) {
            $this->assertSelectorExists('.connexion a[href="' . $lien . '"]');
        }
        $this->assertStringNotContainsString('tailwind.css', (string) $client->getResponse()->getContent());
    }

    public function testInscriptionEtMotDePasseOublie(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/register');
        $this->assertResponseIsSuccessful();
        foreach (['Nom', 'Prenom', 'email', 'Telephone', 'plainPassword'] as $champ) {
            $id = $crawler->filter('[name="registration_form[' . $champ . ']"]')->attr('id');
            $this->assertCount(1, $crawler->filter('label[for="' . $id . '"]'), 'étiquette de ' . $champ);
        }
        $this->assertSelectorExists('[data-montre-mdp]');

        // Erreurs : résumé en haut, champ par champ
        $client->submit($crawler->filter('.connexion form')->form());
        $this->assertSelectorExists('.resume-erreurs[role="alert"]');
        $this->assertSelectorExists('.champ.est-erreur');

        $client->request('GET', '/reset-password');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Mot de passe oublié');
    }
}
