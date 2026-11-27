<?php

namespace App\Tests\Email;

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
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/** E-mail « Votre commande est prête à retirer » : retrait sur place uniquement, une seule fois, adresse et horaires des Paramètres. */
class CommandePreteEmailTest extends KernelTestCase
{
    /** @var list<Email> */
    private array $envoyes = [];

    private function service(bool $echec = false): EmailExpeditionService
    {
        self::bootKernel();
        $c = static::getContainer();
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (Email $e) use ($echec): void {
            if ($echec) {
                throw new \RuntimeException('panne');
            }
            $this->envoyes[] = $e;
        });
        $parametres = new ParametresBoutique(null, ['nom_marque' => 'Perline'], [], ['lieu' => 'Atelier Essai', 'adresse' => '3 rue du Four, Montpellier', 'horaires' => 'Samedi de 10 h à 18 h', 'message' => 'Sonnez à la porte bleue.']);

        return new EmailExpeditionService($mailer, $c->get('twig'), $this->createMock(EntityManagerInterface::class), $c->get(SuiviColis::class), new NullLogger(), $c->get(IdentiteBoutique::class), $parametres);
    }

    private function commande(CommandeStatut $statut = CommandeStatut::PRETE_A_RETIRER, ModeLivraison $mode = ModeLivraison::RETRAIT): Commande
    {
        return (new Commande())->setNumeroCommande('PER-20261127-ABCDEF')->setStatut($statut)->setModeLivraison($mode)
            ->setUser((new User())->setEmail('client@exemple.invalid')->setPrenom('Camille')->setNom('Exemple'));
    }

    public function testLeClientEstPrevenuAvecLeNumeroLAdresseEtLesHoraires(): void
    {
        $commande = $this->commande();

        $this->assertTrue($this->service()->envoyer($commande));

        $this->assertCount(1, $this->envoyes);
        $email = $this->envoyes[0];
        $this->assertSame('Votre commande PER-20261127-ABCDEF est prête à retirer', $email->getSubject());
        $this->assertSame('client@exemple.invalid', $email->getTo()[0]->getAddress());
        $html = (string) $email->getHtmlBody();
        foreach (['PER-20261127-ABCDEF', 'Atelier Essai', '3 rue du Four, Montpellier', 'Samedi de 10 h à 18 h', 'Sonnez à la porte bleue.', 'prête à retirer'] as $attendu) {
            $this->assertStringContainsString($attendu, $html, $attendu);
        }
        $this->assertStringNotContainsString('Suivre mon colis', $html);
        $this->assertNotNull($commande->getEmailExpeditionEnvoyeLe());
    }

    public function testUnSeulEnvoiParCommande(): void
    {
        $service = $this->service();
        $commande = $this->commande();

        $service->envoyer($commande);

        $this->assertFalse($service->envoyer($commande));
        $this->assertCount(1, $this->envoyes);
    }

    /** @dataProvider casSansEnvoi */
    public function testAucunEnvoiHorsDeCeCas(CommandeStatut $statut, ModeLivraison $mode): void
    {
        $this->assertFalse($this->service()->envoyer($this->commande($statut, $mode)));
        $this->assertSame([], $this->envoyes);
    }

    public static function casSansEnvoi(): iterable
    {
        yield 'retrait en préparation' => [CommandeStatut::EN_PREPARATION, ModeLivraison::RETRAIT];
        yield 'retrait déjà retiré' => [CommandeStatut::RETIREE, ModeLivraison::RETRAIT];
        yield 'ancienne commande en retrait « expédiée »' => [CommandeStatut::EXPEDIEE, ModeLivraison::RETRAIT];
        yield 'livraison avec statut de retrait' => [CommandeStatut::PRETE_A_RETIRER, ModeLivraison::LIVRAISON];
    }

    public function testUnePanneDEnvoiPermetUnNouvelEssai(): void
    {
        $commande = $this->commande();

        $this->assertFalse($this->service(true)->envoyer($commande));
        $this->assertNull($commande->getEmailExpeditionEnvoyeLe());
    }
}
