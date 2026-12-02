<?php

namespace App\Demo;

use App\Security\GardeDemo;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Efface les données d'essai du site de démonstration, avant de le réinstaller (app:demo:reinitialiser).
 *
 * Gardé, jamais touché : les comptes de l'ÉQUIPE (administrateur et gestionnaires réels, créés par app:promote-admin ou
 * par l'administrateur), leurs adresses et leur photo de profil, ainsi que les paramètres de la boutique.
 * Effacé : catalogue, commandes, factures, paniers, FAQ, tuiles de l'accueil, journal, tous les autres comptes (clients
 * fictifs, comptes de démonstration, comptes créés par les visiteurs) et les fichiers envoyés.
 */
final class PurgeDemo
{
    /** Tables vidées entièrement : les données d'essai. */
    public const TABLES = [
        'composition_box_personnalisable', 'composition_panier_personnalisable', 'ligne_commande', 'ligne_panier',
        'commande_historique', 'avis', 'facture', 'facture_compteur', 'commande', 'panier', 'user_favoris',
        'box_composition', 'tuile_accueil', 'produit_image', 'box', 'produit', 'faq_entree', 'journal_admin',
        'reset_password_request',
    ];

    public function __construct(
        private Connection $base,
        private ComptesDemo $comptes,
        #[Autowire('%kernel.project_dir%')] private string $racine,
        #[Autowire(param: 'factures_dir')] private string $dossierFactures,
    ) {
    }

    /**
     * Comptes de l'équipe : un rôle d'administration réel (ROLE_ADMIN ou ROLE_GESTIONNAIRE enregistré sur le compte),
     * jamais un compte de démonstration.
     *
     * @return array<int, string> identifiant => e-mail
     */
    public function equipe(): array
    {
        $equipe = [];
        foreach ($this->base->fetchAllAssociative('SELECT id, email, roles FROM `user`') as $ligne) {
            $roles = json_decode((string) $ligne['roles'], true);
            $roles = \is_array($roles) ? $roles : [];
            $administration = \in_array('ROLE_ADMIN', $roles, true) || \in_array('ROLE_GESTIONNAIRE', $roles, true);
            $demo = \in_array(GardeDemo::ROLE_ADMIN_DEMO, $roles, true) || \in_array(GardeDemo::ROLE_CLIENT_DEMO, $roles, true)
                || $this->comptes->estCompteDemo((string) $ligne['email']);
            if ($administration && !$demo) {
                $equipe[(int) $ligne['id']] = (string) $ligne['email'];
            }
        }

        return $equipe;
    }

    /**
     * Efface les données d'essai de la base (une seule transaction : tout ou rien).
     *
     * @return array{equipe: int, comptes: int} comptes de l'équipe gardés, comptes effacés
     */
    public function purgerBase(): array
    {
        $equipe = array_keys($this->equipe());
        $avant = (int) $this->base->fetchOne('SELECT COUNT(*) FROM `user`');

        $this->base->beginTransaction();
        try {
            $this->base->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            foreach (self::TABLES as $table) {
                $this->base->executeStatement(sprintf('DELETE FROM `%s`', $table));
            }
            if ($equipe === []) {
                $this->base->executeStatement('DELETE FROM adresse');
                $this->base->executeStatement('DELETE FROM `user`');
            } else {
                $this->base->executeStatement('DELETE FROM adresse WHERE user_id IS NULL OR user_id NOT IN (?)', [$equipe], [ArrayParameterType::INTEGER]);
                $this->base->executeStatement('DELETE FROM `user` WHERE id NOT IN (?)', [$equipe], [ArrayParameterType::INTEGER]);
            }
            $this->base->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            $this->base->commit();
        } catch (\Throwable $erreur) {
            $this->base->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            $this->base->rollBack();
            throw $erreur;
        }

        return ['equipe' => \count($equipe), 'comptes' => $avant - \count($equipe)];
    }

    /**
     * Efface les fichiers d'essai : factures et avoirs PDF, photos envoyées (sauf les photos de profil de l'équipe).
     * À appeler après purgerBase().
     */
    public function purgerFichiers(): void
    {
        $fs = new Filesystem();
        if (is_dir($this->dossierFactures)) {
            $fs->remove((new Finder())->in($this->dossierFactures)->depth(0)->ignoreDotFiles(false));
        }

        $avatarsEquipe = array_filter(array_map('strval', $this->base->fetchFirstColumn('SELECT avatar FROM `user` WHERE avatar IS NOT NULL')));
        $uploads = $this->racine . '/public/uploads';
        foreach (['produits', 'boxs', 'accueil', 'avatars'] as $dossier) {
            if (!is_dir($uploads . '/' . $dossier)) {
                continue;
            }
            foreach ((new Finder())->files()->in($uploads . '/' . $dossier) as $fichier) {
                if ($dossier === 'avatars' && \in_array($fichier->getFilename(), $avatarsEquipe, true)) {
                    continue;
                }
                $fs->remove($fichier->getPathname());
            }
        }
    }
}
