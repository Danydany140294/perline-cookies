<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Repository\BoxRepository;
use App\Repository\ProduitRepository;
use App\Service\MeilleuresVentes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProduitsController extends AbstractController
{
    #[Route('/produits', name: 'app_produits')]
    public function index(ProduitRepository $produitRepository, BoxRepository $boxRepository, MeilleuresVentes $meilleuresVentes): Response
    {
        // Tous les cookies ACTIFS : ceux en rupture sont affichés avec le badge « Indisponible » et l'achat désactivé
        $produits = $produitRepository->findAffichables(['name' => 'ASC']);

        return $this->render('Page/produits.html.twig', [
            'produits' => $produits,
            'vitrine' => self::vitrine($produitRepository->findMisEnAvant(), $produitRepository->findNouveautes(), $meilleuresVentes->liste(4)),
            'box_personnalisable' => $boxRepository->findOneBy(['type' => 'personnalisable', 'isActive' => true]),
        ]);
    }

    /**
     * Carrousel « À la une » : cookies mis à la une (administration), puis nouveautés (dates saisies), puis meilleures
     * ventes (ventes réelles ; vide si elles sont insuffisantes). Un cookie n'y figure qu'une fois, avec sa première étiquette.
     *
     * @param list<Produit> $aLaUne
     * @param list<Produit> $nouveautes
     * @param list<Produit> $ventes
     *
     * @return list<array{p: Produit, tag: string, classe: string}>
     */
    public static function vitrine(array $aLaUne, array $nouveautes, array $ventes): array
    {
        $vus = [];
        $vitrine = [];
        foreach ([['Vedette', 'vedette', $aLaUne], ['Nouveauté', 'nouveaute', $nouveautes], ['Meilleure vente', 'vente', $ventes]] as [$tag, $classe, $liste]) {
            foreach ($liste as $p) {
                if (!isset($vus[spl_object_id($p)])) {
                    $vus[spl_object_id($p)] = true;
                    $vitrine[] = ['p' => $p, 'tag' => $tag, 'classe' => $classe];
                }
            }
        }

        return $vitrine;
    }
}
