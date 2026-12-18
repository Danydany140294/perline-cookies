<?php

namespace App\Controller;

use App\Entity\Box;
use App\Repository\BoxRepository;
use App\Repository\ProduitRepository;
use App\Twig\SiteExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class BoxController extends AbstractController
{
    /**
     * Affiche la page des boxes avec :
     * - La box personnalisable en vedette
     * - Les boxes fixes disponibles
     * - Les produits pour composer la box personnalisable
     */
    #[Route('/box', name: 'app_box')]
    public function index(
        Request $request,
        BoxRepository $boxRepository,
        ProduitRepository $produitRepository,
    ): Response {
        // ========== BOXES FIXES ==========
        // Récupère toutes les boxes fixes (non personnalisables)
        // avec leurs produits associés (jointure pour éviter N+1)
        $boxesFixes = $boxRepository->createQueryBuilder('b')
            ->leftJoin('b.compositions', 'c')
            ->addSelect('c')
            ->leftJoin('c.produit', 'p')
            ->addSelect('p')
            ->where('b.type = :type')
            ->andWhere('b.createur IS NULL')
            ->andWhere('b.isActive = true')
            ->setParameter('type', 'fixe')
            ->orderBy('b.nom', 'ASC')
            ->getQuery()
            ->getResult();

        // ========== BOX PERSONNALISABLE ==========
        // Récupère le template de box personnalisable
        // (une seule box personnalisable par site)
        $boxPersonnalisable = $boxRepository->createQueryBuilder('b')
            ->where('b.type = :type')
            ->andWhere('b.createur IS NULL')
            ->andWhere('b.isActive = true')
            ->setParameter('type', 'personnalisable')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        // ========== PRODUITS DISPONIBLES ==========
        // Récupère tous les produits disponibles pour composer la box
        // Retourne des objets Produit (pas d'array) pour Twig
        $produits = $produitRepository->findDisponibles(['name' => 'ASC']);

        return $this->render('Page/box.html.twig', [
            'boxes_fixes' => $boxesFixes,
            'box_personnalisable' => $boxPersonnalisable,
            'produits' => $produits,
            'taille_demandee' => self::tailleDemandee($request->query->all()['taille'] ?? null, $boxPersonnalisable),
        ]);
    }

    /**
     * Taille demandée par le lien /box?taille=N#composer (cadran de l'accueil, bandeau de /produits, en-tête de /box) : 6, 12 ou 24,
     * et seulement si cette taille a un prix. Sinon null : le composeur garde sa taille par défaut.
     */
    public static function tailleDemandee(mixed $valeur, ?Box $box): ?int
    {
        if (null === $box || !\is_string($valeur) || !preg_match('/^\d{1,2}$/', $valeur)) {
            return null;
        }
        $taille = (int) $valeur;

        return \in_array($taille, Box::TAILLES_PERSO, true) && null !== $box->getPrixPourTaille($taille) ? $taille : null;
    }

    /**
     * Fiche d'une box toute prête (comme la fiche d'un cookie) : /box/{id}/{nom-de-la-box}. Seules les box fixes actives
     * de la boutique ont une fiche ; la box personnalisable se compose sur la page des box. Mauvais nom : redirection.
     */
    #[Route('/box/{id}/{slug}', name: 'app_box_fiche', requirements: ['id' => '\d+', 'slug' => '[a-z0-9-]*'], defaults: ['slug' => ''], methods: ['GET'])]
    public function fiche(int $id, string $slug, BoxRepository $boxRepository): Response
    {
        $box = $boxRepository->find($id);
        if (!$box instanceof Box || 'fixe' !== $box->getType() || null !== $box->getCreateur() || !$box->isActive()) {
            throw $this->createNotFoundException('Cette box n\'est pas (ou plus) proposée.');
        }
        $exact = SiteExtension::slug((string) $box->getNom());
        if ($slug !== $exact) {
            return $this->redirectToRoute('app_box_fiche', ['id' => $id, 'slug' => $exact], Response::HTTP_MOVED_PERMANENTLY);
        }
        $autres = array_values(array_filter(
            $boxRepository->findBy(['type' => 'fixe', 'isActive' => true, 'createur' => null], ['nom' => 'ASC']),
            static fn (Box $b): bool => $b->getId() !== $box->getId(),
        ));

        return $this->render('Page/box_fiche.html.twig', [
            'box' => $box,
            'autres' => \array_slice($autres, 0, 3),
            'box_personnalisable' => $boxRepository->findOneBy(['type' => 'personnalisable', 'isActive' => true, 'createur' => null]),
        ]);
    }
}
