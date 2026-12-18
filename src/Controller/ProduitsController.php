<?php

namespace App\Controller;

use App\Entity\Produit;
use App\Repository\BoxRepository;
use App\Repository\ProduitRepository;
use App\Service\MeilleuresVentes;
use App\Twig\SiteExtension;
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
        // photos qui défilent derrière le bandeau « Envie d'un assortiment ? » : les mêmes cookies que le cadran de l'accueil (ordre de création, 16 au plus)
        $saveurs = $produits;
        usort($saveurs, static fn (Produit $a, Produit $b): int => $a->getId() <=> $b->getId());

        return $this->render('Page/produits.html.twig', [
            'produits' => $produits,
            'vitrine' => self::vitrine($produitRepository->findMisEnAvant(), $produitRepository->findNouveautes(), $meilleuresVentes->liste(4)),
            'box_personnalisable' => $boxRepository->findOneBy(['type' => 'personnalisable', 'isActive' => true]),
            'saveurs' => \array_slice($saveurs, 0, 16),
        ]);
    }

    /**
     * Fiche d'un cookie : /produits/{id}/{nom-du-cookie}. Le nom dans l'adresse n'est là que pour la lecture : une adresse
     * au nom faux ou absent est redirigée (301) vers l'adresse exacte. Un cookie désactivé ou hors de sa période de vente
     * n'a pas de fiche (404), comme il n'apparaît pas dans la liste.
     */
    #[Route('/produits/{id}/{slug}', name: 'app_produit', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]*'], defaults: ['slug' => ''], methods: ['GET'])]
    public function fiche(int $id, string $slug, ProduitRepository $produitRepository): Response
    {
        $affichables = $produitRepository->findAffichables(['name' => 'ASC']);
        $produit = null;
        foreach ($affichables as $p) {
            if ($p->getId() === $id) {
                $produit = $p;
                break;
            }
        }
        if (null === $produit) {
            throw $this->createNotFoundException('Ce cookie n\'est pas (ou plus) proposé.');
        }
        $exact = SiteExtension::slug((string) $produit->getName());
        if ($slug !== $exact) {
            return $this->redirectToRoute('app_produit', ['id' => $id, 'slug' => $exact], Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->render('Page/produit.html.twig', [
            'produit' => $produit,
            // Produits complémentaires automatiques : d'autres cookies en vente
            'autres' => \array_slice(array_values(array_filter($affichables, static fn (Produit $p): bool => $p !== $produit && $p->isAchetable())), 0, 3),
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
