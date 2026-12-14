<?php

namespace App\DataFixtures;

use App\Entity\Produit;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;

class ProduitFixtures extends Fixture
{
    /** Conservation des cookies de démonstration ; le poids reste vide (non affiché sur les fiches, réglage des Paramètres) */
    public const CONSERVATION = 'À conserver dans une boîte hermétique, à l\'abri de la chaleur et de l\'humidité. À consommer de préférence dans les 5 jours suivant la réception.';

    public function load(ObjectManager $manager): void
    {
        $faker = Factory::create('fr_FR');

        // Cookie 1 : Pistache Cannelle
        $cookie1 = new Produit();
        $cookie1->setName('Cookie Pistache Cannelle');
        $cookie1->setDescription('Un délicieux cookie aux éclats de pistache, relevé d\'une touche de cannelle, pour une saveur raffinée et épicée');
        $cookie1->setPrix($faker->randomFloat(2, 3.5, 4.5));
        $cookie1->setStock($faker->numberBetween(20, 80));
        $cookie1->setImage('cookie-pistache-cannelle.jpg');
        $cookie1->setAllergenes(['gluten', 'oeufs', 'lait', 'fruits_a_coque']); // blé, œufs, beurre, pistaches
        $cookie1->setIngredients('Farine de blé, beurre, sucre roux, pistaches, œufs, cannelle, sel, poudre à lever.');
        $cookie1->setConservation(self::CONSERVATION);
        $manager->persist($cookie1);
        $this->addReference('produit_0', $cookie1);

        // Cookie 2 : Pêche Caramel
        $cookie2 = new Produit();
        $cookie2->setName('Cookie Pêche Caramel');
        $cookie2->setDescription('Un cookie gourmand aux morceaux de pêche fondante et caramel onctueux, parfait pour les amateurs de saveurs fruitées');
        $cookie2->setPrix($faker->randomFloat(2, 3.5, 4.5));
        $cookie2->setStock($faker->numberBetween(20, 80));
        $cookie2->setImage('cookie-peche-caramel.jpg');
        $cookie2->setAllergenes(['gluten', 'oeufs', 'lait']); // blé, œufs, beurre et crème du caramel
        $cookie2->setIngredients('Farine de blé, beurre, sucre, pêches séchées, caramel (sucre, crème, beurre), œufs, sel, poudre à lever.');
        $cookie2->setConservation(self::CONSERVATION);
        $manager->persist($cookie2);
        $this->addReference('produit_1', $cookie2);

        // Cookie 3 : Noisette Vanille
        $cookie3 = new Produit();
        $cookie3->setName('Cookie Noisette Vanille');
        $cookie3->setDescription('Un cookie classique et réconfortant aux éclats de noisettes torréfiées et à la douce vanille Bourbon');
        $cookie3->setPrix($faker->randomFloat(2, 3.5, 4.5));
        $cookie3->setStock($faker->numberBetween(20, 80));
        $cookie3->setImage('cookie-noisette-vanille.jpg');
        $cookie3->setAllergenes(['gluten', 'oeufs', 'lait', 'fruits_a_coque']); // blé, œufs, beurre, noisettes
        $cookie3->setIngredients('Farine de blé, beurre, sucre roux, noisettes torréfiées, œufs, extrait de vanille, sel, poudre à lever.');
        $cookie3->setConservation(self::CONSERVATION);
        $manager->persist($cookie3);
        $this->addReference('produit_2', $cookie3);

        // Cookie 4 : Macadamia Framboise
        $cookie4 = new Produit();
        $cookie4->setName('Cookie Macadamia Framboise');
        $cookie4->setDescription('L\'alliance parfaite entre le croquant des noix de macadamia et l\'acidité des framboises séchées');
        $cookie4->setPrix($faker->randomFloat(2, 4.0, 5.0));
        $cookie4->setStock($faker->numberBetween(20, 80));
        $cookie4->setImage('cookie-macadamia-framboise.jpg');
        $cookie4->setAllergenes(['gluten', 'oeufs', 'lait', 'fruits_a_coque']); // blé, œufs, beurre, noix de macadamia
        $cookie4->setIngredients('Farine de blé, beurre, sucre, noix de macadamia, framboises séchées, œufs, sel, poudre à lever.');
        $cookie4->setConservation(self::CONSERVATION);
        $manager->persist($cookie4);
        $this->addReference('produit_3', $cookie4);

        // Cookie 5 : Fruits Rouges
        $cookie5 = new Produit();
        $cookie5->setName('Cookie Fruits Rouges');
        $cookie5->setDescription('Un cookie aux notes acidulées avec un mélange généreux de fraises, framboises et myrtilles séchées');
        $cookie5->setPrix($faker->randomFloat(2, 3.5, 4.5));
        $cookie5->setStock($faker->numberBetween(20, 80));
        $cookie5->setImage('cookie-fruits-rouges.jpg');
        $cookie5->setAllergenes(['gluten', 'oeufs', 'lait']); // blé, œufs, beurre
        $cookie5->setIngredients('Farine de blé, beurre, sucre, fraises, framboises et myrtilles séchées, œufs, sel, poudre à lever.');
        $cookie5->setConservation(self::CONSERVATION);
        $manager->persist($cookie5);
        $this->addReference('produit_4', $cookie5);

        // Cookie 6 : Cookies & Cream (nom générique, sans marque déposée)
        $cookie6 = new Produit();
        $cookie6->setName('Cookie Cookies & Cream');
        $cookie6->setDescription('Un cookie généreux qui marie la douceur du chocolat blanc aux brisures croquantes de cacao');
        $cookie6->setPrix(4.5);
        $cookie6->setStock($faker->numberBetween(20, 80));
        $cookie6->setImage('cookie-cookies-cream.jpg');
        $cookie6->setAllergenes(['gluten', 'oeufs', 'lait', 'soja']); // blé, œufs, beurre et chocolat blanc (lait, lécithine de soja)
        $cookie6->setIngredients('Farine de blé, beurre, sucre, chocolat blanc (sucre, beurre de cacao, lait entier en poudre, émulsifiant : lécithine de soja), brisures de biscuit au cacao (farine de blé, sucre, cacao maigre), œufs, sel, poudre à lever.');
        $cookie6->setConservation(self::CONSERVATION);
        $manager->persist($cookie6);
        $this->addReference('produit_5', $cookie6);

        $manager->flush();
    }
}
