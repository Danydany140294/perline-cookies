# Perline Cookies

**Boutique en ligne de cookies artisanaux, réutilisable en marque blanche.**
Symfony 6.4 LTS · PHP 8.4 · MySQL 8.4 · Stripe · Docker. Conçue pour un vrai petit commerce : paiement, stock,
factures, livraison ou retrait, administration complète, et une apparence qui se change par un seul réglage.

<p align="center"><img src=".github/vitrine/accueil.png" alt="Accueil sur ordinateur" width="72%"> <img src=".github/vitrine/accueil-mobile.png" alt="Accueil sur mobile" width="22%"></p>

| Fiche produit | Boxes | Paiement |
|---|---|---|
| ![Fiche produit](.github/vitrine/fiche.png) | ![Boxes](.github/vitrine/boxes.png) | ![Paiement](.github/vitrine/paiement.png) |

| Administration (clair) | Administration (sombre) | Deux thèmes, un réglage |
|---|---|---|
| ![Administration](.github/vitrine/admin-clair.png) | ![Administration, mode sombre](.github/vitrine/admin-sombre.png) | ![Thème Pistache](.github/vitrine/theme-pistache.png) |

## Essayer la démonstration

Le site de démonstration propose deux comptes d'essai, affichés sur la page de connexion : **client** (commander, payer
avec la carte de test Stripe `4242 4242 4242 4242`, suivre ses commandes et factures) et **administrateur démo** (toute
l'administration : commandes et statuts, stock, catalogue, accueil, FAQ, version mobile). Les actions qui changeraient le
site pour les visiteurs suivants (paramètres, utilisateurs, suppressions, mots de passe) sont désactivées, et les données
d'essai sont remises à neuf chaque nuit.

## Fonctionnalités

**Boutique**
- Catalogue de cookies avec allergènes (14 allergènes réglementaires), photos optimisées (AVIF/WebP, plusieurs tailles).
- Boxes toutes faites (12 cookies, composition, stock et allergènes calculés) et box personnalisable (3 tailles).
- Panier en fenêtre et en pleine page ; paiement en 4 étapes ; connexion ou création de compte **sans quitter le paiement**.
- Paiement **Stripe Checkout** ; confirmation par webhook signé, idempotent, rejouable ; page de confirmation qui se met à jour seule.
- Livraison à domicile (forfait, seuil de gratuité, jours d'expédition, fermetures) ou retrait sur place.
- Espace client : commandes, suivi, factures PDF, adresses, profil.
- Pages légales alimentées par les paramètres ; bandeau cookies sans traceur ; plan du site et `robots.txt`.

**Gestion**
- Administration EasyAdmin, thème maison clair/sombre : tableau de bord (alertes de stock, chiffre d'affaires HT/TTC),
  commandes, catalogue avec miniatures et pastilles de disponibilité, paniers, exports CSV, journal des actions.
- Statuts de commande en **workflow** (transitions contrôlées, historique complet) ; stock retiré au paiement confirmé, jamais négatif.
- Factures et avoirs PDF numérotés, TVA figée à la commande ; remboursements depuis Stripe.
- Deux rôles (gestionnaire, administrateur) ; administration mobile pour l'atelier.

**Marque blanche**
- Nom, identité légale, contact, livraison, réseaux, fonctions facultatives (favoris, avis, fidélité) : tout dans l'écran **Paramètres**.
- Couleurs et polices en **thèmes** (`public/css/site/themes/`) : deux thèmes livrés, un réglage pour passer de l'un à l'autre.
- Mode démonstration (bandeau, filigrane « sans valeur fiscale ») ; installateur de démo aux données clairement fictives.

**Exploitation**
- Tout dans Docker (Caddy + HTTPS automatique, PHP-FPM, worker d'e-mails, tâches planifiées, MySQL).
- Sauvegarde quotidienne chiffrée (`age`), copiée hors du serveur, restauration en une commande.
- Surveillance (`/sante`), alertes par e-mail, vérification de la configuration avant mise en ligne.

## Technologies

| Domaine | Outils |
|---|---|
| Serveur | PHP 8.4, Symfony 6.4 LTS (Workflow, Messenger, Scheduler, RateLimiter), Doctrine ORM, MySQL 8.4 |
| Administration | EasyAdmin 4 |
| Paiement | Stripe Checkout et webhooks |
| Front | Twig, CSS et JavaScript maison (sans framework), polices hébergées, aucune ressource externe hors Stripe.js |
| PDF | Dompdf (factures, avoirs) |
| Infrastructure | Docker Compose, Caddy, age, rclone |
| Qualité | PHPUnit, PHPStan, Playwright (parcours complets et tests visuels), GitHub Actions |

## Lancer en une commande (Docker)

```bash
cp .env.example .env && docker compose up -d --build --wait && docker compose exec app sh -c "php bin/console doctrine:migrations:migrate -n && php bin/console app:demo:installer"
```

Puis ouvrir <https://localhost> (certificat local de Caddy : le navigateur demande de l'accepter la première fois). Les données de la démo sont fictives (adresses `@exemple.fr`), le mode démonstration est actif
et les paiements passent par les clés de **test** Stripe à renseigner dans `.env`.
Aucun compte administrateur n'est créé : s'inscrire sur le site, puis
`docker compose exec app php bin/console app:promote-admin <e-mail>`.

Installation sur un serveur : copier `.env.example` en `.env`, remplir chaque valeur (tout y est expliqué), `chmod 600 .env`, puis la même commande. Sauvegarde, restauration : voir [Exploitation](#exploitation-au-quotidien).

## Tests

```bash
php bin/phpunit                         # tests unitaires et fonctionnels
vendor/bin/phpstan analyse              # analyse statique
cd tests/e2e && npm ci && npm run e2e   # parcours complets dans un vrai navigateur (base jetable, Stripe simulé)
cd tests/e2e && npm run visuel         # tests visuels des pages principales (ordinateur et mobile)
```

L'intégration continue (GitHub Actions) installe, audite les dépendances (`composer audit`), vérifie le conteneur,
les gabarits, les migrations et le schéma, puis lance PHPUnit et PHPStan.

## Exploitation au quotidien

| Pour… | Commande |
|---|---|
| voir l'état des services | `docker compose ps` |
| lire un journal | `docker compose logs -f app` (ou `worker`, `taches`, `web`) |
| sauvegarder maintenant | `bin/sauvegarder --ici` |
| restaurer | `bin/restaurer restauration/<archive>.tar.gz.age restauration/cle-privee.txt` |
| mettre à jour | voir [Mettre à jour le site](#mettre-à-jour-le-site) (migrations essayées sur une copie d'abord) |
| vérifier avant la mise en ligne | `docker compose exec app php bin/console app:verifier-production` |

### Mettre à jour le site

Sur le serveur, dans le dossier du projet. Noter d'abord la version en place : `git describe --tags --always` (elle
servira en cas de retour arrière).

1. Récupérer la nouvelle version : `git fetch --tags` puis `git checkout <nouveau-tag>` (ou `git pull`).
2. Essayer ses migrations sur une **copie** de la base : `bin/tester-migrations`. Le script construit l'image de la
   nouvelle version, copie la base en place dans une base jetable, lance `doctrine:migrations:migrate` puis
   `doctrine:schema:validate`, compare les nombres de lignes (commandes, factures, comptes, produits, boxes) et
   supprime la copie. Le site en ligne n'est ni arrêté ni modifié. Pour partir d'une archive plutôt que de la base
   actuelle : `bin/tester-migrations restauration/<archive>.tar.gz.age restauration/cle-privee.txt`.
   **Si le script échoue : ne pas déployer.** Revenir au tag noté (`git checkout <ancien-tag>`) ; le site n'a pas bougé.
3. Sauvegarder : `bin/sauvegarder` (archive horodatée, celle qu'on restaurerait en cas de retour arrière).
4. Déployer : `docker compose up -d --build --wait` puis
   `docker compose exec app php bin/console doctrine:migrations:migrate -n`.
5. Contrôler : `docker compose ps` (tout « healthy »), `https://<domaine>/sante`, une page produit, la connexion
   administrateur, `docker compose exec app php bin/console app:verifier-production`, et l'arrivée d'un e-mail
   (formulaire de contact du site) avec liens et logo corrects.

## Services Docker

| Service | Rôle |
|---|---|
| `web` | Caddy : HTTPS automatique (Let's Encrypt), fichiers publics et photos |
| `app` | PHP-FPM : le site |
| `worker` | envoi des e-mails aux clients (nouveaux essais automatiques) |
| `taches` | tâches planifiées : nettoyages, factures manquantes, sauvegarde de 3 h 30, surveillance |
| `base` | MySQL, jamais ouverte vers Internet |

Développement local : `symfony serve` (ou `php -S 127.0.0.1:8000 -t public`) avec les outils `docker compose -f compose.yaml -f compose.dev.yaml up -d` (MySQL, Mailpit, phpMyAdmin) ;
bibliothèques du front : `npm ci && npm run front` (copie Swiper dans `public/vendor/`).

## Licence

© 2026 Dany Dauberton. Tous droits réservés. Ce code est publié pour être consulté, pas réutilisé : aucune
copie, modification ni exploitation sans accord écrit de l'auteur (voir [`LICENSE`](LICENSE)).
