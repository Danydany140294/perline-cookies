<?php

namespace App\Controller;

use App\Service\IdentiteBoutique;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Fichiers de description du site pour les navigateurs et les moteurs de recherche (nom de la marque tiré des paramètres). */
class SeoController extends AbstractController
{
    #[Route('/manifest.webmanifest', name: 'app_manifest', methods: ['GET'])]
    public function manifeste(IdentiteBoutique $boutique): JsonResponse
    {
        $reponse = new JsonResponse([
            'name' => $boutique->get('nom_marque'),
            'short_name' => $boutique->get('nom_marque'),
            'description' => $boutique->get('description'),
            'lang' => 'fr',
            'start_url' => '/',
            'display' => 'browser',
            'background_color' => '#FAF7F2',
            'theme_color' => '#9A6B58',
            'icons' => [
                ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ]);
        $reponse->headers->set('Content-Type', 'application/manifest+json');
        $reponse->setPublic();
        $reponse->setMaxAge(3600);

        return $reponse;
    }
}
