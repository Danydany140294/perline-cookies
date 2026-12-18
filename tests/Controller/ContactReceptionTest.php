<?php

namespace App\Tests\Controller;

use App\Demo\PurgeDemo;
use App\Entity\Commande;
use App\Entity\User;
use App\Enum\CommandeStatut;
use App\Enum\ModeLivraison;
use App\Service\EmailExpeditionService;
use App\Service\IdentiteBoutique;
use App\Service\ParametresBoutique;
use App\Service\SuiviColis;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * « E-mail de réception des messages » : destinataire du formulaire de contact, jamais affiché.
 * « E-mail de contact » ne sert plus qu'à l'affichage public.
 * Les réglages sont remplacés dans le conteneur (sans base de données) avant la première requête.
 */
class ContactReceptionTest extends WebTestCase
{
    private const PUBLIC = 'public@exemple.invalid';
    private const ALERTES = 'alertes-privees@exemple.invalid';
    private const RECEPTION = 'reception-secrete@exemple.invalid';

    /** @param array<string, string> $emails */
    private function client(array $emails): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();
        $client->setServerParameter('REMOTE_ADDR', '10.'.random_int(1, 254).'.'.random_int(1, 254).'.'.random_int(1, 254));
        $this->remplacerReglages($emails);

        return $client;
    }

    /** @param array<string, string> $emails */
    private function remplacerReglages(array $emails): void
    {
        $c = static::getContainer();
        $c->set(ParametresBoutique::class, new ParametresBoutique(
            null,
            $emails + $c->getParameter('boutique'),
            $c->getParameter('livraison'),
            $c->getParameter('retrait'),
        ));
    }

    private function envoyerMessage(KernelBrowser $client): Email
    {
        $crawler = $client->request('GET', '/contact');
        $this->assertResponseIsSuccessful();
        $form = $crawler->selectButton('Envoyer le message')->form();
        $form->setValues(['contact' => [
            'nom' => 'Camille Martin',
            'email' => 'camille@example.com',
            'sujet' => 'question',
            'message' => 'Bonjour, avez-vous une box sans noisette ?',
        ]]);
        $client->submit($form);
        $this->assertResponseRedirects('/contact');
        $this->assertEmailCount(1);

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }

    /** @return list<string> */
    private static function destinataires(Email $email): array
    {
        return array_map(static fn ($a) => $a->getAddress(), $email->getTo());
    }

    public function testLeFormulaireEnvoieALAdresseDeReceptionQuandElleEstRenseignee(): void
    {
        $client = $this->client(['email_contact' => self::PUBLIC, 'email_alertes' => self::ALERTES, 'email_reception_contact' => self::RECEPTION]);

        $this->assertSame([self::RECEPTION], self::destinataires($this->envoyerMessage($client)));
    }

    public function testSansAdresseDeReceptionLeFormulaireEnvoieALAdresseDesAlertes(): void
    {
        $client = $this->client(['email_contact' => self::PUBLIC, 'email_alertes' => self::ALERTES, 'email_reception_contact' => '']);

        $this->assertSame([self::ALERTES], self::destinataires($this->envoyerMessage($client)));
    }

    public function testEnDernierRecoursLeFormulaireEnvoieALAdresseDeContact(): void
    {
        $client = $this->client(['email_contact' => self::PUBLIC, 'email_alertes' => '', 'email_reception_contact' => '']);

        $this->assertSame([self::PUBLIC], self::destinataires($this->envoyerMessage($client)));
    }

    public function testLeReglageEstDansLEcranParametresGroupeContactAvecSonAide(): void
    {
        $champ = ParametresBoutique::CHAMPS['boutique.email_reception_contact'] ?? null;

        $this->assertNotNull($champ);
        $this->assertSame('Contact', $champ['groupe']);
        $this->assertSame('E-mail de réception des messages', $champ['label']);
        $this->assertSame(ParametresBoutique::TYPE_EMAIL, $champ['type']);
        $this->assertStringContainsString('Adresse qui reçoit les messages du formulaire. Jamais affichée sur le site.', $champ['aide']);
        $this->assertArrayNotHasKey('requis', $champ, 'Facultatif : vide = e-mail des alertes, puis e-mail de contact');
        $this->assertSame('', static::getContainer()->getParameter('boutique')['email_reception_contact'], 'Vide par défaut');
    }

    public function testLAdresseDeReceptionNApparaitDansAucunePagePublique(): void
    {
        $client = $this->client(['email_contact' => self::PUBLIC, 'email_alertes' => self::ALERTES, 'email_reception_contact' => self::RECEPTION]);

        foreach (['/', '/produits', '/box', '/contact', '/faq', '/mentions-legales', '/conditions-generales-de-vente', '/politique-de-confidentialite', '/gestion-des-cookies', '/login', '/register'] as $url) {
            $client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
            $html = (string) $client->getResponse()->getContent();
            $this->assertStringNotContainsString(self::RECEPTION, $html, $url);
            $this->assertStringNotContainsString(self::ALERTES, $html, $url);
            $this->assertStringContainsString(self::PUBLIC, $html, $url.' : l\'adresse publique reste affichée (pied de page)');
        }
    }

    public function testLAdresseDeReceptionNEstPasDansLesDonneesStructurees(): void
    {
        $client = $this->client(['email_contact' => self::PUBLIC, 'email_alertes' => self::ALERTES, 'email_reception_contact' => self::RECEPTION]);

        $crawler = $client->request('GET', '/');
        $jsonLd = implode("\n", $crawler->filter('script[type="application/ld+json"]')->each(static fn ($n) => $n->text()));

        $this->assertStringContainsString('"Organization"', $jsonLd);
        $this->assertStringContainsString(self::PUBLIC, $jsonLd);
        $this->assertStringNotContainsString(self::RECEPTION, $jsonLd);
        $this->assertStringNotContainsString(self::ALERTES, $jsonLd);
    }

    public function testLAdresseDeReceptionNEstDansAucunEmailAuxClients(): void
    {
        self::bootKernel();
        $this->remplacerReglages(['email_contact' => self::PUBLIC, 'email_alertes' => self::ALERTES, 'email_reception_contact' => self::RECEPTION]);
        $c = static::getContainer();
        $envoyes = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (Email $e) use (&$envoyes): void {
            $envoyes[] = $e;
        });
        $service = new EmailExpeditionService($mailer, $c->get('twig'), $this->createMock(EntityManagerInterface::class), $c->get(SuiviColis::class), new NullLogger(), $c->get(IdentiteBoutique::class), $c->get(ParametresBoutique::class));
        $commande = (new Commande())->setNumeroCommande('PER-20261218-ABCDEF')->setStatut(CommandeStatut::PRETE_A_RETIRER)->setModeLivraison(ModeLivraison::RETRAIT)
            ->setUser((new User())->setEmail('client@exemple.invalid')->setPrenom('Camille')->setNom('Exemple'));

        $this->assertTrue($service->envoyer($commande));
        $this->assertCount(1, $envoyes);
        $html = (string) $envoyes[0]->getHtmlBody();
        $this->assertStringContainsString(self::PUBLIC, $html, 'Le cadre des e-mails aux clients affiche l\'adresse publique');
        $this->assertStringNotContainsString(self::RECEPTION, $html);
        $this->assertStringNotContainsString(self::ALERTES, $html);
        $this->assertStringNotContainsString(self::RECEPTION, (string) $envoyes[0]->getTextBody());
    }

    public function testLaRemiseANeufDeLaNuitNeTouchePasAuxParametres(): void
    {
        $this->assertNotContains('parametre_boutique', PurgeDemo::TABLES, 'Le réglage (table parametre_boutique) survit à la purge de démonstration');
    }

    public function testAucunGabaritNiAucunTexteAfficheNeLitLeReglage(): void
    {
        $racine = dirname(__DIR__, 2);
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine.'/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $f) {
            $this->assertStringNotContainsString('email_reception_contact', (string) file_get_contents((string) $f), (string) $f);
        }

        // Côté PHP, seuls l'écran Paramètres, l'identité de la boutique et le formulaire de contact le connaissent
        $utilisateurs = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine.'/src', \FilesystemIterator::SKIP_DOTS)) as $f) {
            $code = (string) file_get_contents((string) $f);
            if (str_contains($code, 'email_reception_contact') || str_contains($code, 'emailReceptionContact')) {
                $utilisateurs[] = str_replace('\\', '/', substr((string) $f, strlen($racine) + 1));
            }
        }
        sort($utilisateurs);
        $this->assertSame(['src/Controller/ContactController.php', 'src/Service/IdentiteBoutique.php', 'src/Service/ParametresBoutique.php'], $utilisateurs);
    }
}
