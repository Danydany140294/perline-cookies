# Perline Cookies

Boutique en ligne de cookies artisanaux (Symfony 6.4, PHP 8.4, MySQL 8.4), réutilisable en marque blanche.
Tout tourne dans Docker, **à l'identique** sur un PC et sur un serveur : seul le fichier `.env` change.

Guide pas à pas pour changer de serveur : **« Changer de serveur » (PDF)**, conservé hors du projet.

## Ce qui tourne

| Service | Rôle |
|---|---|
| `web` | Caddy : HTTPS automatique (Let's Encrypt), fichiers publics et photos |
| `app` | PHP-FPM : le site |
| `worker` | envoi des e-mails aux clients (nouveaux essais automatiques) |
| `taches` | tâches planifiées : nettoyages, factures manquantes, sauvegarde de 3 h 30, surveillance |
| `base` | MySQL, jamais ouverte vers Internet |

Le site ne charge rien depuis Internet (aucun CDN), sauf Stripe.js pour le paiement.

## Installer

Prérequis : un serveur Linux avec Docker, les ports 80 et 443 ouverts, un nom de domaine pointant vers lui.

```bash
git clone <dépôt> perline && cd perline
cp .env.example .env && chmod 600 .env     # puis remplir .env (chaque valeur y est expliquée)
```

- **Remettre en ligne un site existant** : déposer l'archive (et la clé privée) dans `restauration/`, puis
  `bin/restaurer restauration/perline-AAAA-MM-JJ-HHMM.tar.gz.age restauration/cle-privee.txt`
- **Site de démonstration** (données fictives, @exemple.fr) :
  `docker compose up -d --build --wait`, puis
  `docker compose exec app php bin/console doctrine:migrations:migrate -n` et
  `docker compose exec app php bin/console app:demo:installer`

Puis vérifier la configuration : `docker compose exec app php bin/console app:verifier-production`.
Aucun compte administrateur n'est créé : s'inscrire sur le site, puis `docker compose exec app php bin/console app:promote-admin <e-mail>`.

## Au quotidien

| Pour… | Commande |
|---|---|
| voir l'état des services | `docker compose ps` |
| lire un journal | `docker compose logs -f app` (ou `worker`, `taches`, `web`) |
| sauvegarder maintenant (et copier l'archive dans `sauvegardes/`) | `bin/sauvegarder --ici` |
| mettre à jour le site | `bin/sauvegarder` puis `git pull` puis `docker compose up -d --build --wait` puis `docker compose exec app php bin/console doctrine:migrations:migrate -n` |
| liste des tâches planifiées | `docker compose exec taches php bin/console debug:scheduler` |
| état de santé (pour un service de surveillance) | `https://<domaine>/sante` |

Sauvegarde : base + `public/uploads` + factures + fiche de contrôle, chiffrée (`age`), copiée hors du serveur (`rclone`),
14 jours et 8 dimanches gardés. Une sauvegarde ou une tâche en échec, une erreur grave du site : alerte par e-mail.

## Développement

`symfony serve` avec la base de développement habituelle ; outils locaux (Mailpit, phpMyAdmin) :
`docker compose -f compose.yaml -f compose.dev.yaml up -d`. Tests : `php bin/phpunit`, puis `cd e2e && npm run e2e`.
Front : `npm ci && npm run front` recopie les bibliothèques dans `public/vendor/` et recompile Tailwind.

Documentation détaillée : `docs/` (mise en ligne, mise à jour de la production, nouveau client, règles métier, sécurité).
