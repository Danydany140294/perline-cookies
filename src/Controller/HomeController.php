<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Repository\BoxRepository;
use App\Repository\ProduitRepository;
use App\Service\ParametresBoutique;
use App\Service\TuilesAccueil;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    /** Nombre de cookies de la rubrique « Nos cookies » de l'accueil */
    public const NB_COOKIES_ACCUEIL = 3;

    #[Route('/', name: 'app_home')]
    public function index(
        ProduitRepository $produitRepository,
        BoxRepository $boxRepository,
        TuilesAccueil $tuilesAccueil,
        ParametresBoutique $parametres,
    ): Response {
        $affichables = $produitRepository->findAffichables(['id' => 'ASC']);
        $nouveautes = $produitRepository->findNouveautes();

        $boxes = $boxRepository->findBy(['type' => 'fixe', 'isActive' => true], ['id' => 'ASC']);
        $boxPersonnalisable = $boxRepository->findOneBy(['type' => 'personnalisable', 'isActive' => true]);

        return $this->render('Page/home.html.twig', [
            'tuiles' => $tuilesAccueil->tuiles([] !== $nouveautes),
            'reglages' => $parametres->accueil(),
            'nouveaute' => $nouveautes[0] ?? null,
            'cookies' => self::cookiesAccueil($produitRepository->findMisEnAvant(), $affichables),
            'nb_saveurs' => \count($affichables),
            'boxes' => $boxes,
            'box_personnalisable' => $boxPersonnalisable,
            // photos des anneaux du cadran « Envie d'un assortiment ? » (16 saveurs au plus)
            'saveurs' => array_slice($affichables, 0, 16),
        ]);
    }

    /**
     * Cookies de la rubrique « Nos cookies » : d'abord ceux mis à la une (dans leur ordre), puis les autres cookies
     * affichés (ceux en vente avant ceux en rupture), sans doublon.
     *
     * @param list<Produit> $aLaUne
     * @param list<Produit> $affichables
     *
     * @return list<Produit>
     */
    public static function cookiesAccueil(array $aLaUne, array $affichables): array
    {
        $enVente = array_filter($affichables, static fn (Produit $p): bool => $p->isAchetable());
        $epuises = array_filter($affichables, static fn (Produit $p): bool => !$p->isAchetable());
        $liste = [];
        foreach ([...$aLaUne, ...$enVente, ...$epuises] as $p) {
            $liste[spl_object_id($p)] = $p;
            if (\count($liste) >= self::NB_COOKIES_ACCUEIL) {
                break;
            }
        }

        return array_values($liste);
    }
}
