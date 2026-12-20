<?php

namespace App\Controller;

use App\Repository\BoxRepository;
use App\Repository\ProduitRepository;
use App\Service\IdentiteBoutique;
use App\Twig\SiteExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Fichiers de description du site pour les navigateurs et les moteurs de recherche (nom de la marque tiré des paramètres). */
class SeoController extends AbstractController
{
    #[Route('/manifest.webmanifest', name: 'app_manifest', methods: ['GET'])]
    public function manifeste(IdentiteBoutique $boutique): JsonResponse
    {
        $reponse = new JsonResponse([
            'name' => $boutique->get('nom_marque'),
            'short_name' => $boutique->nomCourt(),
            'description' => $boutique->get('description'),
            'lang' => 'fr',
            'dir' => 'ltr',
            // Ajouté à l'écran d'accueil : s'ouvre en plein écran, comme une application (sans barres du navigateur)
            'id' => '/',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#FAF7F2',
            'theme_color' => '#62253E',
            'icons' => [
                ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ],
        ]);
        $reponse->headers->set('Content-Type', 'application/manifest+json');
        $reponse->setPublic();
        $reponse->setMaxAge(3600);

        return $reponse;
    }

    /** Pages publiques à proposer aux moteurs de recherche (route => priorité) */
    public const PAGES_SITEMAP = [
        'app_home' => '1.0', 'app_produits' => '0.9', 'app_box' => '0.9', 'app_faq' => '0.5', 'app_contact' => '0.4',
        'app_mentions_legales' => '0.1', 'app_cgv' => '0.1', 'app_politique_confidentialite' => '0.1', 'app_gestion_cookies' => '0.1',
    ];

    /** Zones jamais utiles aux moteurs de recherche (comptes, paiement, administration) */
    public const ZONES_PRIVEES = ['/admin', '/compte', '/user', '/panier', '/paiement', '/login', '/register', '/reset-password', '/verification-email', '/webhook', '/sante', '/clear-commande-session'];

    #[Route('/robots.txt', name: 'app_robots', methods: ['GET'])]
    public function robots(IdentiteBoutique $boutique): Response
    {
        $lignes = ['User-agent: *'];
        if ($boutique->modeDemo()) {
            // Démonstration : la fausse boutique ne doit pas apparaître dans les résultats de recherche
            $lignes[] = 'Disallow: /';
        } else {
            foreach (self::ZONES_PRIVEES as $zone) {
                $lignes[] = 'Disallow: '.$zone;
            }
            $lignes[] = '';
            $lignes[] = 'Sitemap: '.$this->generateUrl('app_sitemap', [], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        $reponse = new Response(implode("\n", $lignes)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $reponse->setPublic();
        $reponse->setMaxAge(3600);

        return $reponse;
    }

    #[Route('/sitemap.xml', name: 'app_sitemap', methods: ['GET'])]
    public function sitemap(ProduitRepository $produits, BoxRepository $boxes): Response
    {
        // Date de dernière modification du catalogue (pour les pages qui l'affichent)
        $catalogue = null;
        foreach ($produits->findAffichables() as $produit) {
            $date = $produit->getDateModification() ?? $produit->getDateCreation();
            if (null !== $date && (null === $catalogue || $date > $catalogue)) {
                $catalogue = $date;
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (self::PAGES_SITEMAP as $route => $priorite) {
            $xml .= '  <url><loc>'.htmlspecialchars($this->generateUrl($route, [], UrlGeneratorInterface::ABSOLUTE_URL), ENT_XML1).'</loc>';
            if (null !== $catalogue && in_array($route, ['app_home', 'app_produits', 'app_box'], true)) {
                $xml .= '<lastmod>'.$catalogue->format('Y-m-d').'</lastmod>';
            }
            $xml .= '<priority>'.$priorite.'</priority></url>'."\n";
        }
        // Fiche de chaque cookie affiché au catalogue
        foreach ($produits->findAffichables() as $produit) {
            $url = $this->generateUrl('app_produit', ['id' => $produit->getId(), 'slug' => SiteExtension::slug((string) $produit->getName())], UrlGeneratorInterface::ABSOLUTE_URL);
            $date = $produit->getDateModification() ?? $produit->getDateCreation();
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc>'.(null !== $date ? '<lastmod>'.$date->format('Y-m-d').'</lastmod>' : '').'<priority>0.7</priority></url>'."\n";
        }
        // Fiche de chaque box toute prête en vente
        foreach ($boxes->findBy(['type' => 'fixe', 'isActive' => true, 'createur' => null], ['id' => 'ASC']) as $box) {
            $url = $this->generateUrl('app_box_fiche', ['id' => $box->getId(), 'slug' => SiteExtension::slug((string) $box->getNom())], UrlGeneratorInterface::ABSOLUTE_URL);
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc><priority>0.6</priority></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        $reponse = new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
        $reponse->setPublic();
        $reponse->setMaxAge(3600);

        return $reponse;
    }
}
