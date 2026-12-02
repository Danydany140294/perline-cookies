<?php

namespace App\Demo;

/**
 * Données de DÉMONSTRATION (php bin/console app:demo:installer). Tout est fictif et se reconnaît comme tel :
 * e-mails en @exemple.fr, rues « de l'Exemple », numéros de téléphone de la plage réservée à la fiction
 * (06 39 98 xx xx), numéros de suivi commençant par « DEMO ». Les prix, stocks, ingrédients et poids sont
 * plausibles mais inventés pour la démonstration : à remplacer par les vrais dans l'administration.
 * Photos : public/asset/originales/produits/<image> et public/asset/originales/boxs/<image>.
 */
final class DonneesDemo
{
    public const MENTION = 'Information de démonstration.';

    /** Nom => [image, prix TTC, stock, allergènes, poids (g), description, ingrédients] */
    public const COOKIES = [
        'Cookie Chocolat' => ['cookie-chocolat.jpg', 3.50, 60, ['gluten', 'oeufs', 'lait', 'soja'], 85,
            'Le grand classique : pâte dorée au beurre et gros morceaux de chocolat noir fondant.',
            'Farine de blé, beurre, sucre roux, chocolat noir 55 % (soja), œufs, sel de Guérande, levure.'],
        'Cookie Double Chocolat' => ['cookie-double-chocolat.jpg', 3.90, 45, ['gluten', 'oeufs', 'lait', 'soja'], 90,
            'Une pâte au cacao intense, parsemée de pépites de chocolat blanc.',
            'Farine de blé, beurre, sucre, cacao, chocolat blanc (lait, soja), œufs, sel, levure.'],
        'Cookie Cookies & Cream' => ['cookie-cookies-cream.jpg', 4.20, 40, ['gluten', 'oeufs', 'lait', 'soja'], 90,
            'Des éclats de biscuit au cacao et du chocolat blanc dans une pâte moelleuse.',
            'Farine de blé, beurre, sucre, biscuits au cacao (blé, soja), chocolat blanc (lait), œufs, sel.'],
        'Cookie Pistache Cannelle' => ['cookie-pistache-cannelle.jpg', 4.10, 35, ['gluten', 'oeufs', 'lait', 'fruits_a_coque'], 85,
            'Des éclats de pistache torréfiée et une touche de cannelle douce.',
            'Farine de blé, beurre, sucre roux, pistaches, œufs, cannelle, sel, levure.'],
        'Cookie Pêche Caramel' => ['cookie-peche-caramel.jpg', 4.20, 30, ['gluten', 'oeufs', 'lait'], 90,
            'Des morceaux de pêche moelleux et un filet de caramel au beurre salé.',
            'Farine de blé, beurre, sucre, pêches confites, caramel (crème, beurre), œufs, sel.'],
        'Cookie Noisette Vanille' => ['cookie-noisette-vanille.jpg', 3.90, 50, ['gluten', 'oeufs', 'lait', 'fruits_a_coque'], 85,
            'Noisettes torréfiées et vanille : simple, rond, réconfortant.',
            'Farine de blé, beurre, sucre, noisettes, œufs, vanille, sel, levure.'],
        'Cookie Macadamia Framboise' => ['cookie-macadamia-framboise.jpg', 4.30, 28, ['gluten', 'oeufs', 'lait', 'fruits_a_coque'], 90,
            'Le croquant des noix de macadamia, l\'acidité de la framboise séchée.',
            'Farine de blé, beurre, sucre, noix de macadamia, framboises séchées, chocolat blanc (lait), œufs, sel.'],
        'Cookie Fruits Rouges' => ['cookie-fruits-rouges.jpg', 3.90, 38, ['gluten', 'oeufs', 'lait'], 85,
            'Cranberries et framboises séchées pour une note acidulée.',
            'Farine de blé, beurre, sucre, cranberries, framboises séchées, œufs, sel, levure.'],
        'Cookie Caramel Salé' => ['cookie-caramel-sale.jpg', 4.20, 42, ['gluten', 'oeufs', 'lait'], 90,
            'Un cœur de caramel au beurre salé et quelques cristaux de fleur de sel.',
            'Farine de blé, beurre, sucre, caramel (crème, beurre), œufs, fleur de sel, levure.'],
        'Cookie Beurre de Cacahuète' => ['cookie-beurre-cacahuete.jpg', 4.00, 33, ['gluten', 'oeufs', 'lait', 'arachides'], 90,
            'Beurre de cacahuète crémeux et éclats de cacahuètes grillées.',
            'Farine de blé, beurre de cacahuète, beurre, sucre roux, cacahuètes, œufs, sel.'],
        'Cookie Citron Chocolat Blanc' => ['cookie-citron-chocolat-blanc.jpg', 4.10, 25, ['gluten', 'oeufs', 'lait', 'soja'], 85,
            'Zeste de citron frais et chocolat blanc : vif et gourmand.',
            'Farine de blé, beurre, sucre, chocolat blanc (lait, soja), zeste de citron, œufs, sel.'],
        'Cookie Matcha' => ['cookie-matcha.jpg', 4.40, 20, ['gluten', 'oeufs', 'lait', 'soja'], 85,
            'Thé vert matcha et pépites de chocolat blanc, pour une couleur et un goût uniques.',
            'Farine de blé, beurre, sucre, thé matcha, chocolat blanc (lait, soja), œufs, sel.'],
        'Cookie Avoine Raisins' => ['cookie-avoine-raisins.jpg', 3.70, 30, ['gluten', 'oeufs', 'lait'], 85,
            'Flocons d\'avoine et raisins secs, la recette d\'antan.',
            'Flocons d\'avoine, farine de blé, beurre, sucre roux, raisins secs, œufs, cannelle, sel.'],
        'Cookie Spéculoos' => ['cookie-speculoos.jpg', 4.00, 36, ['gluten', 'oeufs', 'lait', 'soja'], 90,
            'Des éclats de biscuit aux épices et une pâte au sucre roux.',
            'Farine de blé, beurre, sucre roux, biscuits aux épices (blé, soja), œufs, épices, sel.'],
        'Cookie Triple Chocolat' => ['cookie-triple-chocolat.jpg', 4.50, 32, ['gluten', 'oeufs', 'lait', 'soja'], 95,
            'Chocolat noir, au lait et blanc : pour les vrais amateurs.',
            'Farine de blé, beurre, sucre, chocolats noir, au lait et blanc (lait, soja), œufs, sel.'],
    ];

    /** Les cookies « à la une » (dans l'ordre) */
    public const A_LA_UNE = ['Cookie Chocolat', 'Cookie Caramel Salé', 'Cookie Pistache Cannelle'];

    /**
     * Boxes classiques : nom => [image, prix TTC, description, [cookie => quantité]]. Toutes contiennent 12 cookies ; les saveurs sont celles visibles sur la photo de chaque box (thème pour la Box Surprise).
     */
    public const BOXES = [
        'Box Découverte' => ['box-decouverte.jpg', 19.90, 'Douze cookies pour découvrir la gamme : deux de chacun des incontournables de l\'atelier.',
            ['Cookie Pêche Caramel' => 2, 'Cookie Noisette Vanille' => 2, 'Cookie Caramel Salé' => 2, 'Cookie Matcha' => 2, 'Cookie Pistache Cannelle' => 2, 'Cookie Triple Chocolat' => 2]],
        'Box Gourmande' => ['box-gourmande.jpg', 24.90, 'Douze recettes généreuses, pour les grandes envies de chocolat et de caramel.',
            ['Cookie Cookies & Cream' => 2, 'Cookie Caramel Salé' => 2, 'Cookie Citron Chocolat Blanc' => 2, 'Cookie Pistache Cannelle' => 2, 'Cookie Matcha' => 2, 'Cookie Triple Chocolat' => 2]],
        'Box Prestige' => ['box-prestige.jpg', 34.90, 'Douze cookies d\'exception dans un coffret à offrir.',
            ['Cookie Macadamia Framboise' => 2, 'Cookie Citron Chocolat Blanc' => 2, 'Cookie Matcha' => 1, 'Cookie Chocolat' => 1,
                'Cookie Avoine Raisins' => 1, 'Cookie Caramel Salé' => 2, 'Cookie Pistache Cannelle' => 2, 'Cookie Triple Chocolat' => 1]],
        'Box Surprise' => ['box-surprise.png', 22.90, 'La sélection du moment, choisie par l\'atelier : douze cookies.',
            ['Cookie Spéculoos' => 4, 'Cookie Beurre de Cacahuète' => 4, 'Cookie Pêche Caramel' => 4]],
        'Box Dessert' => ['box-dessert.jpg', 21.90, 'Douze cookies à partager en fin de repas, du plus intense au plus fruité.',
            ['Cookie Triple Chocolat' => 2, 'Cookie Pistache Cannelle' => 2, 'Cookie Macadamia Framboise' => 2,
                'Cookie Chocolat' => 2, 'Cookie Caramel Salé' => 2, 'Cookie Matcha' => 2]],
    ];

    /** Box personnalisable : prix par taille (6, 12, 24 cookies) */
    public const BOX_PERSONNALISABLE = ['Box Personnalisable', 'box-personnalisable.png', [6 => 12.99, 12 => 19.99, 24 => 29.99],
        'Composez votre box : 6, 12 ou 24 cookies, au choix parmi toute la gamme.'];

    /** Clients fictifs : [prénom, nom, ville, code postal] (rue et téléphone sont générés) */
    public const CLIENTS = [
        ['Camille', 'Exemple', 'Montpellier', '34000'],
        ['Léo', 'Démo', 'Lyon', '69003'],
        ['Inès', 'Fictif', 'Nantes', '44000'],
        ['Hugo', 'Modèle', 'Lille', '59000'],
        ['Jade', 'Essai', 'Bordeaux', '33000'],
        ['Nathan', 'Exemple', 'Strasbourg', '67000'],
        ['Lina', 'Démo', 'Toulouse', '31000'],
        ['Tom', 'Fictif', 'Rennes', '35000'],
    ];

    /**
     * Commandes : [client (index), il y a N jours, mode (livraison|retrait), statut final, lignes].
     * Lignes : ['cookie', nom, quantité] | ['box', nom, quantité] | ['perso', taille, [cookie => quantité]].
     */
    public const COMMANDES = [
        [0, 21, 'livraison', 'livree', [['box', 'Box Découverte', 1], ['cookie', 'Cookie Chocolat', 4]]],
        [1, 18, 'livraison', 'livree', [['perso', 12, ['Cookie Caramel Salé' => 4, 'Cookie Matcha' => 4, 'Cookie Spéculoos' => 4]]]],
        [2, 15, 'retrait', 'retiree', [['box', 'Box Gourmande', 1]]],
        [3, 12, 'livraison', 'remboursee', [['box', 'Box Prestige', 1]]],
        [4, 9, 'livraison', 'expediee', [['cookie', 'Cookie Triple Chocolat', 6], ['cookie', 'Cookie Pêche Caramel', 3]]],
        [5, 7, 'livraison', 'expediee', [['perso', 24, ['Cookie Chocolat' => 8, 'Cookie Double Chocolat' => 8, 'Cookie Cookies & Cream' => 8]]]],
        [6, 5, 'retrait', 'prete_a_retirer', [['box', 'Box Surprise', 1], ['cookie', 'Cookie Citron Chocolat Blanc', 2]]],
        [7, 4, 'livraison', 'en_preparation', [['box', 'Box Découverte', 2]]],
        [0, 3, 'livraison', 'confirmee', [['perso', 6, ['Cookie Pistache Cannelle' => 3, 'Cookie Macadamia Framboise' => 3]]]],
        [1, 2, 'retrait', 'confirmee', [['cookie', 'Cookie Avoine Raisins', 4], ['cookie', 'Cookie Beurre de Cacahuète', 4]]],
        [2, 1, 'livraison', 'payee', [['box', 'Box Gourmande', 1], ['cookie', 'Cookie Matcha', 2]]],
        [3, 1, 'livraison', 'annulee', [['cookie', 'Cookie Noisette Vanille', 6]]],
        [4, 0, 'livraison', 'payee', [['perso', 12, ['Cookie Fruits Rouges' => 6, 'Cookie Caramel Salé' => 6]]]],
    ];

    /** Commandes du compte client de démonstration (même forme que COMMANDES, sans le numéro de client). */
    public const COMMANDES_CLIENT_DEMO = [
        [10, 'livraison', 'livree', [['box', 'Box Découverte', 1], ['cookie', 'Cookie Pistache Cannelle', 2]]],
        [1, 'retrait', 'prete_a_retirer', [['perso', 6, ['Cookie Chocolat' => 3, 'Cookie Noisette Vanille' => 3]]]],
    ];

    /** FAQ de démonstration : [rubrique (FaqEntree::RUBRIQUES), question, réponse]. */
    public const FAQ = [
        ['livraison', 'Quels sont les délais de livraison ?', 'Les commandes sont préparées en 2 jours ouvrés, expédiées du lundi au mercredi, puis livrées en 2 à 5 jours ouvrés. ' . self::MENTION],
        ['livraison', 'Puis-je retirer ma commande sur place ?', 'Oui, gratuitement : vous recevez un e-mail dès que votre commande est prête, avec l\'adresse et les horaires. ' . self::MENTION],
        ['conservation', 'Combien de temps se conservent les cookies ?', '5 jours dans une boîte hermétique, à l\'abri de la chaleur. ' . self::MENTION],
        ['allergenes', 'Où trouver les allergènes ?', 'Sur la fiche de chaque cookie et dans le récapitulatif avant le paiement. ' . self::MENTION],
        ['commandes', 'Comment suivre ma commande ?', 'Dans « Mon compte », rubrique Commandes : statut, suivi du colis et factures. ' . self::MENTION],
        ['paiement', 'Le paiement est-il sécurisé ?', 'Oui : il passe par Stripe, la boutique ne voit jamais votre numéro de carte. ' . self::MENTION],
    ];
}
