<?php

namespace App\Controller;

use App\Exploitation\Sauvegardes;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * État de santé du site, pour un service de surveillance extérieur (UptimeRobot, Healthchecks...) :
 * 200 si le site fonctionne, 503 sinon (base injoignable, disque presque plein). Aucune donnée personnelle.
 */
class SanteController
{
    public const DISQUE_MINIMUM_POURCENT = 5;

    #[Route('/sante', name: 'app_sante', methods: ['GET'])]
    public function __invoke(Connection $connexion, Sauvegardes $sauvegardes): JsonResponse
    {
        $etat = ['base' => 'ok', 'disque_libre_pourcent' => null, 'derniere_sauvegarde' => null];
        $ok = true;

        try {
            $connexion->fetchOne('SELECT 1');
        } catch (\Throwable) {
            $etat['base'] = 'injoignable';
            $ok = false;
        }

        $libre = @disk_free_space($sauvegardes->dossierUploads()) ?: @disk_free_space('.');
        $total = @disk_total_space('.');
        if ($libre !== false && $total) {
            $etat['disque_libre_pourcent'] = (int) floor(100 * $libre / $total);
            $ok = $ok && $etat['disque_libre_pourcent'] >= self::DISQUE_MINIMUM_POURCENT;
        }

        $fichier = $sauvegardes->dossier() . '/derniere.json';
        if (is_file($fichier)) {
            $derniere = (array) json_decode((string) file_get_contents($fichier), true);
            $etat['derniere_sauvegarde'] = $derniere['derniere_reussie'] ?? null;
        }

        $reponse = new JsonResponse(['statut' => $ok ? 'ok' : 'erreur'] + $etat, $ok ? 200 : 503);
        $reponse->headers->set('Cache-Control', 'no-store');

        return $reponse;
    }
}
