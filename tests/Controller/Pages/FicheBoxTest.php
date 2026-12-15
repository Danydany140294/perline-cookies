<?php

namespace App\Tests\Controller\Pages;

use App\Entity\Box;
use App\Entity\BoxProduit;
use App\Entity\Produit;
use App\Twig\SiteExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Fiche d'une box toute prête : /box/{id}/{nom}, liée depuis la page des box, comme la fiche d'un cookie. */
class FicheBoxTest extends WebTestCase
{
    private const MARQUE = 'ZzFicheBox';
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->nettoyer();
    }

    protected function tearDown(): void
    {
        $this->nettoyer();
        parent::tearDown();
    }

    private function nettoyer(): void
    {
        $this->em->createQuery('DELETE FROM '.BoxProduit::class.' c WHERE c.box IN (SELECT b.id FROM '.Box::class.' b WHERE b.nom LIKE :m)')->setParameter('m', self::MARQUE.'%')->execute();
        $this->em->createQuery('DELETE FROM '.Box::class.' b WHERE b.nom LIKE :m')->setParameter('m', self::MARQUE.'%')->execute();
        $this->em->createQuery('DELETE FROM '.Produit::class.' p WHERE p.name LIKE :m')->setParameter('m', self::MARQUE.'%')->execute();
    }

    private function creerBox(string $type = 'fixe'): Box
    {
        $cookie = (new Produit())->setName(self::MARQUE.' Cookie')->setPrix(3.5)->setDescription('Essai')->setImage('essai.png')->setStock(30)->setIsActive(true);
        $box = (new Box())->setNom(self::MARQUE.' Gourmande '.$type)->setPrix(24.9)->setDescription('Box d\'essai')->setType($type)->setImage('essai.png')->setIsActive(true);
        $box->addComposition((new BoxProduit())->setProduit($cookie)->setQuantite(6));
        $this->em->persist($cookie);
        $this->em->persist($box);
        $this->em->flush();

        return $box;
    }

    public function testChaqueBoxToutePreteASaFicheLieeDepuisSaCarte(): void
    {
        $box = $this->creerBox();
        $adresse = '/box/'.$box->getId().'/'.SiteExtension::slug((string) $box->getNom());

        $crawler = $this->client->request('GET', '/box');
        $this->assertGreaterThan(0, $crawler->filter('.box-carte a[href="'.$adresse.'"]')->count(), 'La carte mène à la fiche.');

        $crawler = $this->client->request('GET', $adresse);
        $this->assertResponseIsSuccessful();
        $this->assertSame((string) $box->getNom(), trim($crawler->filter('h1')->text()));
        $this->assertSelectorExists('h1[data-une-ligne]');
        $this->assertSelectorTextContains('.fiche__prix', '24,90 €');
        $this->assertSelectorExists('details#allergenes:not([open])');
        $this->assertCount(1, $crawler->filter('.box-fiche__compo li'));
        $this->assertSelectorTextContains('.box-fiche__compo li', '6 × '.self::MARQUE.' Cookie');
        $this->assertSame('/panier/ajouter-box/'.$box->getId(), $crawler->filter('#formAchat')->attr('action'));
    }

    public function testMauvaisNomRedirigeEtBoxPersonnalisableSansFiche(): void
    {
        $box = $this->creerBox();
        $this->client->request('GET', '/box/'.$box->getId().'/mauvais-nom');
        $this->assertResponseRedirects('/box/'.$box->getId().'/'.SiteExtension::slug((string) $box->getNom()), 301);

        $perso = $this->creerBox('personnalisable');
        $this->client->request('GET', '/box/'.$perso->getId());
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/box/999999999');
        $this->assertResponseStatusCodeSame(404);
    }
}
