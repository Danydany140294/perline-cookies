<?php

namespace App\Tests\Controller\Pages;

use App\Entity\Produit;
use App\Service\ParametresBoutique;
use App\Twig\SiteExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Fiche d'un cookie (adresse lisible, redirection vers l'adresse exacte, informations de l'administration). */
class FicheProduitTest extends WebTestCase
{
    private const NOM = 'Cookie Essai Fiche Crème & Noisette';

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $em->createQuery('DELETE FROM '.Produit::class.' p WHERE p.name LIKE :n')->setParameter('n', 'Cookie Essai Fiche%')->execute();
        $em->getConnection()->executeStatement("DELETE FROM parametre_boutique WHERE cle LIKE 'boutique.fiche.%'");
        parent::tearDown();
    }

    private function creer(bool $actif = true, int $stock = 7): Produit
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $p = (new Produit())->setName(self::NOM)->setPrix(4.2)->setDescription('Un cookie d\'essai.')->setImage('essai.jpg')
            ->setStock($stock)->setIsActive($actif)->setIngredients("Farine de blé\nBeurre")->setPoidsGrammes(90);
        $em->persist($p);
        $em->flush();

        return $p;
    }

    public function testNomDansLAdresse(): void
    {
        $this->assertSame('cookie-essai-fiche-creme-noisette', SiteExtension::slug(self::NOM));
        $this->assertSame('cookie-caramel-sale', SiteExtension::slug('Cookie Caramel Salé'));
    }

    public function testFicheRedirectionEtContenu(): void
    {
        $client = static::createClient();
        $p = $this->creer();
        $exacte = '/produits/'.$p->getId().'/cookie-essai-fiche-creme-noisette';

        // Adresse sans nom ou au nom faux : redirection permanente vers l'adresse exacte
        foreach (['/produits/'.$p->getId(), '/produits/'.$p->getId().'/autre-nom'] as $adresse) {
            $client->request('GET', $adresse);
            $this->assertResponseRedirects($exacte, 301);
        }

        $crawler = $client->request('GET', $exacte);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', self::NOM);
        $this->assertSelectorTextContains('.fiche__prix', '4,20 €');
        // Formulaire d'ajout réel (sans JavaScript), quantité bornée au stock
        $form = $crawler->filter('form#formAchat[data-ajout]');
        $this->assertSame('/panier/ajouter-produit/'.$p->getId(), $form->attr('action'));
        $this->assertSame('7', $form->filter('input[name="quantite"]')->attr('max'));
        // Informations de l'administration ; « Information à venir » pour ce qui est vide
        $details = $crawler->filter('.fiche__details')->text();
        $this->assertStringContainsString('Farine de blé', $details);
        // Poids masqué par défaut (réglage « Afficher le poids » désactivé), même renseigné ; jamais « Information à venir » pour lui
        $this->assertStringNotContainsString('90 g', $details);
        $this->assertCount(0, $crawler->filter('.fiche__details summary')->reduce(static fn ($s): bool => 'Poids' === trim($s->text())));
        $this->assertStringContainsString('Information à venir', $details); // conservation vide
        $this->assertStringNotContainsString('tailwind.css', (string) $client->getResponse()->getContent());

        // La fiche est dans le plan du site
        $client->request('GET', '/sitemap.xml');
        $this->assertStringContainsString($exacte.'</loc>', (string) $client->getResponse()->getContent());
    }

    public function testPoidsAfficheSeulementSiLeReglageEstActive(): void
    {
        $client = static::createClient();
        $p = $this->creer();
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement(
            "INSERT INTO parametre_boutique (cle, valeur, modifie_le) VALUES ('boutique.fiche.afficher_poids', 'true', NOW())"
        );
        static::getContainer()->get(ParametresBoutique::class)->reset(); // surcharges relues à la prochaine lecture

        $crawler = $client->request('GET', '/produits/'.$p->getId().'/cookie-essai-fiche-creme-noisette');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('90 g', $crawler->filter('.fiche__details')->text());
    }

    public function testMentionDeFabricationReglable(): void
    {
        $client = static::createClient();
        $p = $this->creer();
        $adresse = '/produits/'.$p->getId().'/cookie-essai-fiche-creme-noisette';
        $connexion = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $regler = static function (string $valeur) use ($connexion): void {
            $connexion->executeStatement(
                "INSERT INTO parametre_boutique (cle, valeur, modifie_le) VALUES ('boutique.fiche.mention_fabrication', :v, NOW())
                 ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)",
                ['v' => json_encode($valeur, JSON_UNESCAPED_UNICODE)]
            );
            static::getContainer()->get(ParametresBoutique::class)->reset();
        };

        // Valeur par défaut (config/boutique.yaml) : la phrase d'aujourd'hui
        $crawler = $client->request('GET', $adresse);
        $this->assertStringContainsString('Fabrication artisanale en France.', $crawler->filter('.fiche__reassure')->text());

        // Texte libre
        $regler('Recette maison, cuite le jour de l\'expédition.');
        $crawler = $client->request('GET', $adresse);
        $this->assertStringContainsString('Recette maison, cuite le jour de l\'expédition.', $crawler->filter('.fiche__reassure')->text());
        $this->assertStringNotContainsString('Fabrication artisanale', (string) $client->getResponse()->getContent());

        // Vide : phrase masquée
        $regler('');
        $crawler = $client->request('GET', $adresse);
        $this->assertStringNotContainsString('Fabrication artisanale', (string) $client->getResponse()->getContent());
        $this->assertCount(0, $crawler->filter('.fiche__reassure svg + span')->reduce(static fn ($s): bool => str_contains($s->text(), 'Recette maison')));
    }

    public function testCookieDesactiveSansFiche(): void
    {
        $client = static::createClient();
        $p = $this->creer(false);
        $client->request('GET', '/produits/'.$p->getId().'/cookie-essai-fiche-creme-noisette');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testCookieEpuiseSansFormulaire(): void
    {
        $client = static::createClient();
        $p = $this->creer(true, 0);
        $crawler = $client->request('GET', '/produits/'.$p->getId().'/cookie-essai-fiche-creme-noisette');
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('#formAchat'));
        $this->assertSelectorTextContains('.fiche__badges', 'Indisponible');
    }
}
