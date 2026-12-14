<?php

namespace App\Tests\Demo;

use App\DataFixtures\BoxFixtures;
use App\DataFixtures\ProduitFixtures;
use App\Entity\Box;
use App\Entity\Produit;
use Doctrine\Common\DataFixtures\ReferenceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Données de démonstration des fixtures (cookies et box) : réalistes et cohérentes. Les fixtures sont chargées dans une
 * transaction annulée à la fin : la base de test n'est pas modifiée.
 */
class FixturesDemonstrationTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ReferenceRepository $references;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->references = new ReferenceRepository($this->em);
        $fixtures = new ProduitFixtures();
        $fixtures->setReferenceRepository($this->references);
        $fixtures->load($this->em);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        $this->em->clear();
        parent::tearDown();
    }

    /** @return array<string, Produit> nom => cookie */
    private function cookies(): array
    {
        $cookies = [];
        for ($i = 0; $i < 6; ++$i) {
            $cookie = $this->references->getReference('produit_'.$i, Produit::class);
            \assert($cookie instanceof Produit);
            $cookies[(string) $cookie->getName()] = $cookie;
        }

        return $cookies;
    }

    public function testChaqueCookieDeclareGlutenOeufsEtLait(): void
    {
        foreach ($this->cookies() as $nom => $cookie) {
            $allergenes = $cookie->getAllergenes();
            $this->assertNotNull($allergenes, $nom);
            foreach (['gluten', 'oeufs', 'lait'] as $attendu) { // farine de blé, œufs, beurre
                $this->assertContains($attendu, $allergenes, $nom);
            }
        }
    }

    /** Ingrédient (motif) => allergène réglementaire qu'il apporte */
    private const SOURCES = [
        '/blé/u' => 'gluten',
        '/œufs/u' => 'oeufs',
        '/beurre(?! de cacao)|lait|crème/u' => 'lait',
        '/pistache|noisette|macadamia|amande|noix/u' => 'fruits_a_coque',
        '/soja/u' => 'soja',
        '/arachide|cacahuète/u' => 'arachides',
    ];

    public function testIngredientsEtConservationRemplisPoidsVide(): void
    {
        foreach ($this->cookies() as $nom => $cookie) {
            $this->assertNotEmpty($cookie->getIngredients(), $nom);
            $this->assertSame(ProduitFixtures::CONSERVATION, $cookie->getConservation(), $nom);
            $this->assertNull($cookie->getPoidsGrammes(), $nom.' : le poids n\'est pas inventé');
        }
    }

    public function testAllergenesCoherentsAvecLesIngredients(): void
    {
        foreach ($this->cookies() as $nom => $cookie) {
            $ingredients = mb_strtolower((string) $cookie->getIngredients());
            $attendus = [];
            foreach (self::SOURCES as $motif => $allergene) {
                if (preg_match($motif, $ingredients)) {
                    $attendus[] = $allergene;
                }
            }
            $declares = $cookie->getAllergenes() ?? [];
            sort($attendus);
            sort($declares);
            $this->assertSame(array_values(array_unique($attendus)), $declares, $nom.' : '.$ingredients);
        }
    }

    public function testDescriptionsDesBoxExactes(): void
    {
        $gamme = array_keys($this->cookies());
        (new BoxFixtures())->load($this->em);
        $boxes = $this->em->getUnitOfWork()->getIdentityMap()[Box::class] ?? [];
        $this->assertCount(5, $boxes);
        $nombres = [2 => 'deux', 3 => 'trois', 4 => 'quatre', 5 => 'cinq', 6 => 'six', 12 => 'douze', 24 => 'vingt-quatre'];

        foreach ($boxes as $box) {
            \assert($box instanceof Box);
            $nom = (string) $box->getNom();
            $description = (string) $box->getDescription();
            // Ni marque, ni origine non prouvée, ni promesse de renouvellement
            $this->assertDoesNotMatchRegularExpression('/valrhona|sicile|chaque mois|premium|luxueu|exclusi|nobles?\b|garanti/iu', $description, $nom);
            if ($box->getCompositions()->isEmpty()) {
                continue; // box personnalisable : le client choisit
            }
            // Le nombre de cookies est affiché par la carte (badge) ; s'il est écrit dans la description, il est exact
            $total = 0;
            $dedans = [];
            foreach ($box->getCompositions() as $composition) {
                $total += $composition->getQuantite();
                $dedans[] = (string) $composition->getProduit()?->getName();
            }
            if (preg_match('/\b(\d+|un|deux|trois|quatre|cinq|six|sept|huit|neuf|dix|onze|douze|vingt-quatre) cookies\b/iu', $description, $m)) {
                $this->assertContains(mb_strtolower($m[1]), [(string) $total, $nombres[$total] ?? ''], $nom.' contient '.$total.' cookies');
            }
            // Saveurs citées = saveurs présentes
            foreach ($gamme as $cookie) {
                $saveur = substr($cookie, \strlen('Cookie '));
                $this->assertSame(\in_array($cookie, $dedans, true), str_contains($description, $saveur), $nom.' / '.$saveur);
            }
        }
    }

    public function testFruitsACoqueEtSojaLaOuIlYEnA(): void
    {
        $cookies = $this->cookies();
        foreach (['Cookie Pistache Cannelle', 'Cookie Noisette Vanille', 'Cookie Macadamia Framboise'] as $nom) {
            $this->assertContains('fruits_a_coque', $cookies[$nom]->getAllergenes() ?? [], $nom);
        }
        foreach (['Cookie Pêche Caramel', 'Cookie Fruits Rouges', 'Cookie Cookies & Cream'] as $nom) {
            $this->assertNotContains('fruits_a_coque', $cookies[$nom]->getAllergenes() ?? [], $nom);
        }
        $this->assertContains('soja', $cookies['Cookie Cookies & Cream']->getAllergenes() ?? []); // lécithine du chocolat blanc
    }
}
