<?php

namespace App\Tests\Controller\Pages;

use App\Entity\Box;
use App\Entity\Produit;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Allergènes de la fiche produit et des box : bloc repliable natif (<details>/<summary>) FERMÉ par défaut, dont le texte
 * reste dans la page (lecteurs d'écran, moteurs, sans JavaScript). Non renseigné = jamais « sans allergène ».
 */
class AllergenesRepliablesTest extends WebTestCase
{
    private const PREFIXE = 'Essai Allergènes Repliés';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->em->createQuery('DELETE FROM '.Box::class.' b WHERE b.nom LIKE :n')->setParameter('n', self::PREFIXE.'%')->execute();
        $this->em->createQuery('DELETE FROM '.Produit::class.' p WHERE p.name LIKE :n')->setParameter('n', 'Cookie '.self::PREFIXE.'%')->execute();
        parent::tearDown();
    }

    /** @param list<string>|null $allergenes */
    private function cookie(string $suffixe, ?array $allergenes): Produit
    {
        $p = (new Produit())->setName('Cookie '.self::PREFIXE.' '.$suffixe)->setPrix(4.0)->setDescription('Essai.')
            ->setImage('essai.jpg')->setStock(10)->setAllergenes($allergenes);
        $this->em->persist($p);

        return $p;
    }

    private function fiche(Produit $p): Crawler
    {
        $this->client->request('GET', '/produits/'.$p->getId());
        $this->assertResponseRedirects();

        return $this->client->followRedirect();
    }

    public function testFicheProduitBlocFermeMaisPresent(): void
    {
        $p = $this->cookie('Connu', ['gluten', 'lait']);
        $this->em->flush();

        $page = $this->fiche($p);
        $bloc = $page->filter('details#allergenes.allergenes-fiche');
        $this->assertCount(1, $bloc);
        $this->assertNull($bloc->attr('open'), 'fermé par défaut');
        $this->assertSame('Allergènes', trim($bloc->filter('summary')->text()));
        // Le contenu est dans la page, même replié
        $this->assertStringContainsString('Gluten', $bloc->filter('.allergenes-fiche__liste')->text());
        $this->assertStringContainsString('Lait', $bloc->filter('.allergenes-fiche__liste')->text());
        $this->assertStringContainsString('Préparé en cuisine, où sont aussi manipulés', $bloc->text());
        $this->assertCount(0, $page->filter('section.allergenes-fiche'));
    }

    public function testFicheProduitNonRenseigneJamaisSansAllergene(): void
    {
        $inconnu = $this->cookie('Inconnu', null);
        $aucun = $this->cookie('Aucun', []);
        $this->em->flush();

        $bloc = $this->fiche($inconnu)->filter('details#allergenes');
        $this->assertNull($bloc->attr('open'));
        $this->assertStringContainsString('Information à venir', $bloc->text());
        $this->assertStringNotContainsString('Aucun des 14', $bloc->text());

        $this->assertStringContainsString('Aucun des 14 allergènes', $this->fiche($aucun)->filter('details#allergenes')->text());
    }

    public function testBoxBlocAllergenesFermeMaisPresent(): void
    {
        $connu = (new Box())->setNom(self::PREFIXE.' A')->setPrix(10.0)->setType('fixe')->setDescription('Essai.')->setImage('essai.jpg');
        $connu->ajouterCookie($this->cookie('Box 1', ['gluten', 'oeufs']), 2);
        $connu->ajouterCookie($this->cookie('Box 2', ['lait', 'soja']), 1);
        $inconnue = (new Box())->setNom(self::PREFIXE.' B')->setPrix(10.0)->setType('fixe')->setDescription('Essai.')->setImage('essai.jpg');
        $inconnue->ajouterCookie($this->cookie('Box 3', null), 1);
        $this->em->persist($connu);
        $this->em->persist($inconnue);
        $this->em->flush();

        $page = $this->client->request('GET', '/box');
        $this->assertResponseIsSuccessful();

        $bloc = $page->filter('#box-'.$connu->getId().' details.box-carte__allergenes');
        $this->assertCount(1, $bloc);
        $this->assertNull($bloc->attr('open'), 'fermé par défaut');
        $this->assertSame('Allergènes', trim($bloc->filter('summary')->text()));
        foreach (['Gluten', 'Œufs', 'Lait', 'Soja'] as $allergene) {
            $this->assertStringContainsString($allergene, $bloc->filter('.box-carte__allerg')->first()->text());
        }
        // Les allergènes ne sont plus cachés dans « Voir la composition »
        $this->assertCount(0, $page->filter('#box-'.$connu->getId().' details.box-carte__compo:not(.box-carte__allergenes) .box-carte__allerg'));

        $blocInconnu = $page->filter('#box-'.$inconnue->getId().' details.box-carte__allergenes');
        $this->assertStringContainsString('Information à venir', $blocInconnu->text());
        $this->assertStringNotContainsString('Aucun des 14', $blocInconnu->text());
    }
}
