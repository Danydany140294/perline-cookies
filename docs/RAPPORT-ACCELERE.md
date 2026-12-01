# Rapport « accéléré » (fusion portabilité, sécurité, phase 5)

Demande de Dany du 28 novembre 2026. Rien n'est poussé, rien n'est fait sur le serveur Hetzner, aucun compte
administrateur n'est créé.

## 1. Fusion portabilité : fait

- `main` : tag `sauvegarde-main-avant-portabilite`, fusion `chapitre/portabilite`, tag `v1.18-portabilite`.
- Photos des boxes : `box-decouverte`, `box-gourmande` remplacent les anciennes ; `box-dessert` devient une nouvelle
  « Box Dessert » (21,90 €, les 6 cookies visibles sur la photo). Branche `chapitre/photos-boxes`, fusionnée, tag
  `v1.18.1-photos-boxes`. Vérifié : démonstration réinstallée dans Docker, page des boxes avec les nouvelles photos.
- Site de démonstration du port 8090 : arrêté, base effacée, dossier `_essai_perline` supprimé.
- Votre dossier principal (`_CreaSelf`, branche `front/phase4-labo`, port 8000) :
  - `main` intégré (tag `sauvegarde-labo-avant-portabilite`). Un conflit : Swiper. Le site garde la version 11
    (`public/vendor/swiper`), le labo garde sa version 14, rangée dans `public/_labo/vendor/swiper`.
  - `.env.local` : ajout de `MESSENGER_TRANSPORT_DSN=sync://`.
  - **Attention, corrigé** : la fusion a retiré du dossier les 142 photos qui étaient suivies par Git (la base les
    utilise). Je les ai remises depuis le tag de sauvegarde, puis `app:uploads:migrer --executer` (144 fichiers
    déplacés vers `public/uploads`) et `app:images:optimiser` (110 variantes).
  - Vérifié : accueil, cookies, boxes, contact, connexion, labo répondent 200, toutes les images aussi (0 erreur).



  - Box Dessert : vous avez confirmé (28 nov.) qu'elle reste une nouvelle box.

## 2. Sécurité (branche `chapitre/securite`, dossier `_CreaSelf_main`)

- Tag `sauvegarde-main-avant-securite`. `composer update` limité à Symfony 6.4 (`extra.symfony.require` passé de
  `^6.4` à `6.4.*` : il autorisait Symfony 7). **`composer audit` : 0 alerte** (avant : 30 sur 12 paquets).
  Mises à jour : EasyAdmin 4.29.18, Twig 3.31.1, Symfony 6.4.51/6.4.52, Doctrine Migrations 3.10, etc.
- Défaut trouvé au passage (venant de la portabilité) : `robots.txt` et `sitemap.xml` contenaient de vrais retours
  à la ligne dans le code ; extrait sur Windows, ils devenaient `\r\n`. Corrigé (`"\n"`).
- PHPUnit 532/532, PHPStan sans erreur. **E2E : 170/170** (169 au premier passage ; le test « alerte de stock »
  échouait parce que les fichiers de l'administration n'étaient pas installés dans ce dossier (`public/bundles`
  absent : l'étape automatique de `composer update` avait échoué faute de fichier `.env`). Après
  `assets:install`, le fichier de test passe 5/5. Ce n'était pas une régression des mises à jour.)
- **Fusionné** : `main` = `432b9d2`, tag `v1.19-securite`. `main` intégré aussi au labo (port 8000).
- **Piège découvert et corrigé** : les dossiers `_CreaSelf_main` et `_CreaSelf` partageaient le même `vendor`
  (lien). Le `composer update` lancé depuis `_CreaSelf_main` avait réécrit la liste des classes avec les chemins de
  ce dossier : votre site du port 8000 a utilisé, pendant environ une heure, le code de `main` pour les classes
  communes. Corrigé : `_CreaSelf_main` et `_CreaSelf_phase5` ont désormais leur propre `vendor`, la liste des classes
  de `_CreaSelf` est régénérée ; les fichiers de l'administration (`assets:install`) sont installés dans les trois
  dossiers. Port 8000 vérifié (labo et administration).


## 3. Phase 5 (branche `front/phase5`, dossier `_CreaSelf_phase5`) : terminée, NON fusionnée

Méthode : les feuilles du labo sont « aplaties » sur vos choix validés (les variantes non retenues disparaissent ;
la priorité des règles reste identique au labo). **Plus de Tailwind ni de Font Awesome** : CSS maison
(`public/css/site/`), icônes SVG en ligne, polices hébergées (`public/fonts/`).

| # | Étape | Commit | Tests |
|---|---|---|---|
| 1 | Socle (polices, jetons, boutons, CSS maison, scripts) + meilleures ventes et réseaux repris du labo | `252c45e`, `5358245` | unitaires |
| 2 | Barre de navigation et barre mobile (recherche sur les vrais cookies, menu compte) | `a43f198` | `BarreNavigationTest` |
| 3 | Pied de page (réseaux des Paramètres, liens réels) | `d0287df` | `PiedDePageTest` |
| 4 | Accueil (bento) : tuiles, réglages, « à la une », nouveautés | `85d8f10` | `AccueilTest` |
| 5 | Liste des cookies (carrousel Swiper 14, filtres, rendu sans JavaScript) | `e89c5c8` | `ListeCookiesTest` |
| 6 | Fiche produit (nouvelle page `/produits/{id}/{nom}`, galerie, lot 4) | `df25702` | `FicheProduitTest` |
| 7 | Page des boxes et composeur (envoi réel au panier) | `50dd20a` | `BoxesTest`, E2E 02 |
| 8 | Fenêtre du panier (feuille sur mobile) | `7ae51bd` | `ModalePanierTest`, E2E 01 |
| 9 | Paiement (accordéon, compte créé au paiement, adresse sur la page) | `e99a767` | `PaiementPageTest` |
| 10 | Espace client (onglets en grille 2 × 2 sur mobile) | `ce06ab9` | `EspaceClientTest` |
| 11 | Connexion, inscription, mot de passe oublié, lien de confirmation | `08c0189` | `ConnexionInscriptionTest` |
| 12 | FAQ et pages d'erreur (500 autonome, sans requête à la base) | `18882ba` | `FaqErreursTest` |
| 13 | Vos réponses : case allergènes obligatoire, photos des boxes, `symfony/workflow` 6.4.* | `7a71686` | `PaiementCheckoutRefusTest` |
| 14 | Contactez-nous et pages légales | `ce40fd0` | `ContactLegalTest` |
| 15 | Panier en pleine page, sous-pages du compte | `7d60b69` | tests contact / panier adaptés |
| 16 | E-mails (couleur prune du labo) | `b919569` | tests des e-mails |
| 17 | Administration sauge sur ardoise, clair / sombre | `55d1bf4` | `AdministrationThemeTest` |
| 18 | Retrait de Tailwind, Font Awesome et anciennes polices (gabarit, image Docker, script du front) | `2a923ee` | `SansCdnTest`, image Docker construite |
| 19 | Corrections trouvées par la suite E2E (voir plus bas) | divers | E2E |

### Vos réponses du 28 novembre : appliquées

1. **Case « J'ai vérifié les allergènes » obligatoire** : contrôlée sur la page ET par le serveur (refus si elle n'est
   pas cochée).
2. **Photos des boxes** : Découverte, Gourmande, Prestige et Dessert ont la photo de votre dossier (démonstration ;
   variantes régénérées aussi dans votre dossier local). La Box Surprise garde sa photo. Votre base locale n'a **pas**
   de « Box Dessert » (elle n'existe que dans la démonstration) : je ne l'ai pas créée dans votre base.
3. Tuile « Nouveauté » à la place de « Allergènes », 4. phrase d'acceptation des CGV : en place.
5. `symfony/workflow` 6.4.0 → 6.4.51 (`composer.json` : `6.4.*`), `composer audit` toujours à 0.

### Changements de fonctionnement à connaître

- **Fiche produit** : nouvelle adresse `/produits/{id}/{nom-du-cookie}` (sans migration ; un nom faux est redirigé).
  Les fiches sont dans le `sitemap.xml`.
- **Paiement** : un visiteur crée son compte sur la page de paiement, puis paie ; une adresse se saisit sur la page.
  Le retour de Stripe affiche **une page de confirmation** (adresse e-mail bien visible, rappel de confirmer
  l'adresse pour un compte créé au paiement), au lieu de la fenêtre qui s'ouvrait sur l'accueil.
- **Contact** : mêmes champs, même envoi (jeton, champ piège, limite de débit) ; défaut corrigé : deux `<main>`.
- **Administration** : EasyAdmin a son propre sélecteur clair / sombre (menu de l'utilisateur, choix mémorisé,
  système par défaut) ; le thème ne remplace que ses variables. EasyAdmin n'accepte que 8 couleurs de badge : certains
  des 12 statuts partagent une couleur, le texte les distingue toujours. `/admin/mobile` (lot 12) avait déjà la palette.
- La page 500 est autonome (la barre du site lit la base de données, souvent en panne lors d'une erreur 500).
- Messages flash : le gabarit n'affiche que les types courants ; le lien de réinitialisation reste réservé au
  développement (garde-fou conservé).

### Proposition (non faite)

Les anciennes pages `/user` (générées au début du projet, réservées aux admins, en double avec EasyAdmin) affichent
l'empreinte des mots de passe : je propose de les supprimer.

### Suite E2E complète (front/phase5)

- **Premier passage : 155 / 170.** Les 15 échecs venaient du nouveau balisage, pas du fonctionnement :
  - vrais défauts corrigés : avertissements cachés qui portaient le rôle « alert » (le premier message lu par les tests
    était un message caché) ; retour de Stripe qui renvoyait vers l'accueil où s'ouvrait l'ancienne fenêtre de succès
    (maintenant une vraie page de confirmation) ; cartes sans identifiant ; liens de la FAQ pas assez visibles ;
  - tests adaptés au nouveau design (sans rien relâcher) : allergènes lus sur la fiche du cookie, boutons visés dans la
    page et non dans la recherche, succès annoncé en « status », jeton du profil, « Offerte », rubriques de la FAQ,
    accueil qui montre d'abord les cookies en vente.
- Les 9 fichiers concernés relancés : tout vert (58/58 + 4/4).
- **Passage final complet : **170 / 170 verts** (22 min 36).**

Autres vérifications : PHPUnit 564 tests verts, PHPStan sans erreur, `composer audit` 0 alerte, image Docker
construite (sans l'étape Tailwind), aucune page du site ne charge plus Tailwind, Font Awesome ni polices tierces.

### Page avant / après

`docs/front/phase5-avant-apres.html` (dans le dossier `_CreaSelf_phase5`) : **16 pages × ordinateur et mobile**,
ancien `main` (v1.19) contre `front/phase5`, côte à côte et avec curseur glissant. Captures (hors Git) dans
`docs/front/captures/phase5/`. Les deux sites lisent la même base de développement. Pages : accueil, cookies, fiche
produit (nouvelle), boxes, panier, fenêtre du panier, paiement (visiteur), connexion, inscription, mot de passe oublié,
contact, FAQ, CGV, cookies, 404, 500. L'espace client et l'administration demandent un compte : non capturés (je ne
crée aucun compte sur votre base) ; vous pouvez les voir en vous connectant.
Pour refaire les captures : `node e2e/audit-front/phase5-avant-apres.mjs` (ancien site sur 8022, phase 5 sur 8021).

### Phase 5 sur le port 8001

Le port 8001 est occupé par **votre serveur d'intégration** (`_CreaSelf_integration`) ; l'arrêter m'a été refusé (c'est
votre processus). La phase 5 tourne donc sur **http://127.0.0.1:8021** (même base que votre site du port 8000).
Pour la passer sur 8001 : fermez le serveur d'intégration (fenêtre où il tourne, ou Gestionnaire des tâches, `php.exe`
avec `-S 127.0.0.1:8001`), puis dans `C:\Users\Dany1\_CreaSelf_phase5` : `php -S 127.0.0.1:8001 -t public`.
L'ancien `main` tourne sur http://127.0.0.1:8022 (pour comparer).

## Pour valider

Rien n'est fusionné ni poussé. Après votre « validé » : `git checkout main ; git merge --no-ff front/phase5`, tag
conseillé `v2.0-phase5`, puis dans votre dossier de travail : `composer install`, `npm ci`, `php bin/console cache:clear`.
Retour en arrière possible à tout moment : la branche `main` (v1.19-securite) n'est pas touchée.

---

## 4. Corrections du 30 novembre (après votre validation de la phase 5)

Toutes sur `front/phase5`, une à une, testées.

1. **Bento** : toute la tuile est cliquable (lien étiré sur la tuile, et secours en JavaScript).
2. **Pied de page** : liens plus espacés ; sur mobile, chaque lien fait 44 px de haut ; le pied reste compact.
3. **Cartes produits** environ 15 % plus petites partout ; textes lisibles, bouton « ajouter » de 44 px.
4. **Boxes à 12 cookies** :
   - les 5 boxes toutes faites (Découverte, Gourmande, Prestige, Surprise, Dessert) contiennent exactement 12 cookies ;
   - compositions choisies d'après la photo et le thème de chaque box ;
   - le badge « 12 cookies » est calculé à partir de la composition ;
   - le texte de la Surprise annonce 12 cookies ;
   - le stock et les allergènes suivent la composition ; les prix ne changent pas ; la photo de la Surprise ne change pas.
   - **Démonstration** : `src/Demo/DonneesDemo.php`.
   - **Votre base locale** :
     - « Cookie Oreo » s'appelle maintenant « Cookie Cookies & Cream » ;
     - la Box Dessert a été créée (21,90 €, photo `box-dessert.jpg`) ;
     - les compositions et les textes sont mis à jour.
     - Sauvegarde faite avant : `_CreaSelf_phase5/var/sauvegarde-locale/avant-boxes-12-*.sql`.
   - Les **données des tests automatiques** (fixtures) gardent leurs anciennes boxes, pour que les tests restent comparables. Ce n'est pas visible sur le site.
5. **Paiement, étape « Mes informations »** : on se connecte sans quitter la page.
   - Deux onglets : « J'ai déjà un compte » (par défaut) et « Je crée mon compte ».
   - Mêmes protections que la page de connexion : jeton anti-falsification, limite d'essais, compte à confirmer.
   - Après connexion :
     - le panier est conservé ;
     - l'étape 1 se ferme avec « Connecté en tant que… » ;
     - l'étape 2 s'ouvre avec vos adresses.
   - Tests : connexion réussie, mauvais mot de passe, compte non confirmé, panier conservé.
6. **Après le paiement : toujours la page de confirmation.**
   - Message : « Merci, votre commande est bien enregistrée ! Un e-mail de confirmation vous attend dans quelques instants à … ».
   - Le panier est vidé dès le retour de Stripe.
   - La page se met à jour toute seule : « Paiement reçu » n'apparaît qu'une fois Stripe confirmé.
   - En cas d'échec réel : un message clair, et l'e-mail « paiement non abouti ».
7. **Webhook sur 8021** : le nouveau secret est dans `_CreaSelf_phase5/.env.local` (hors Git) et le cache est vidé.
   - Événements rejoués : `evt_1Uhb0tCTYtybf7yU6FcKkaTv` et `evt_1UhaxdCTYtybf7yUxwydMNZW`.
   - **PER-20261130-DQPKCG** et **PER-20261130-RATVY9** sont maintenant « Payée » ; les e-mails sont dans Mailpit.
8. **Administration plus visuelle** (même fonctionnement, même fond) :
   - palette « sauge sur ardoise », mode sombre bleu nuit (#0F1624) identique à la maquette ;
   - chaque rubrique du menu a sa couleur (titre et icônes) : Ventes orange brique, Catalogue violet, Paniers bleu, Boutique et clients ambre ;
   - la page active est marquée par un fond et une barre de couleur à gauche ;
   - titres de page plus grands, soulignés d'un trait sauge ;
   - une miniature dans les listes des cookies, des boxes, des lignes de commande, des paniers (3 photos et « +N ») et des lignes de panier ;
   - une grande photo dans les fiches ;
   - pastilles colorées, toujours avec leur texte :
     - disponibilité : « En stock » vert, « Plus que 8 » orange, « Rupture » rouge ;
     - statuts de commande, aussi dans « Dernières commandes » du tableau de bord ;
   - prix en gras ; chiffres clés du tableau de bord plus grands et en couleur ;
   - « Paniers » et « Lignes de panier » ont enfin des colonnes utiles : client, articles, total, dates.

**Anciennes pages `/user` supprimées** (liste, création, fiche, modification, suppression). Elles affichaient l'empreinte des mots de passe. L'administration (rubrique Utilisateurs) les remplace.
- Votre espace client (`/user/mon-compte`) ne change pas.
- Un test vérifie qu'aucune route et aucun lien n'y mènent plus.

Tests : PHPUnit 568 tests OK, PHPStan sans erreur. Nouveaux tests E2E :
- `40-connexion-au-paiement` (4 tests) ;
- `41-admin-visuelle` (3 tests).

**Correction trouvée par la suite complète** : dans un ordre précis de tests, la connexion depuis la page de paiement se
faisait, puis le client se retrouvait déconnecté avec un panier vide.
- Cause : une lecture du panier, partie avant la connexion avec l'ancienne session, revenait après elle et effaçait le cookie de la nouvelle session.
- Correction : la connexion attend désormais la fin des lectures du panier en cours (`perlineSuivre` / `perlineAttendre` dans `socle.js`).

**Suite E2E complète : 177 / 177** (24,7 min). Puis : interrupteurs de l'administration en sauge, et « TTC » à taille normale dans les chiffres clés.

**Page avant / après** : `docs/front/phase5-avant-apres.html`.
- 16 pages publiques, plus 6 pages de l'administration : tableau de bord, commandes, liste et fiche d'un cookie, boxes, paniers.
- Chacune en clair et en sombre, sur ordinateur et sur mobile.
- Les captures de l'administration sont faites sur la base jetable des tests (compte `admin@perline.test` des tests) : aucun compte n'a été créé dans votre base.

---

## 5. Fusion de la phase 5 : faite

- `main` = `a49623e` (fusion `--no-ff` de `front/phase5`).
  - Tag avant : `sauvegarde-main-avant-phase5`.
  - Tag après : `v2.0-phase5`.
  - Rien n'est poussé.
- Votre dossier `C:\Users\Dany1\_CreaSelf` (port 8000) est sur `main` :
  - dépendances installées ;
  - base à jour (aucune migration en attente) ;
  - toutes les pages et les 146 images, styles et scripts répondent ;
  - les photos sont en place.
- Le dossier `_CreaSelf_main` a servi à garder l'ancien site (8022) pour les comparaisons.

## 6. Finitions (branche `chapitre/finitions`)

1. **Second thème « Pistache »** (vert forêt, pistache et crème, polices du système), activé par un seul réglage : Paramètres de la boutique → Apparence → « Thème du site ».
   - Fichier : `public/css/site/themes/pistache.css`, commenté pour servir de modèle à un nouveau thème.
   - Une valeur inconnue retombe sur « perline ».
   - Captures des deux thèmes : `C:\Users\Dany1\Documents\Perline-portfolio\themes\`.
2. **Tests visuels** : `cd e2e ; npm run visuel`.
   - 9 pages (accueil, cookies, fiche, boxes, panier, paiement, connexion, compte, administration) × ordinateur et mobile = 18 comparaisons.
   - Images de référence dans Git, stables sur deux passages.
3. **iPhone (Safari)** : `docs/IPHONE-SAFARI.md`, avec la commande pour ouvrir le site du PC sur le téléphone (même Wi-Fi) et la liste à cocher.
4. **Captures finales pour le portfolio** : `C:\Users\Dany1\Documents\Perline-portfolio\index.html`.
   - Avant / après : accueil, cookies, fiche, boxes, panier, paiement, compte, administration (clair et sombre).
   - Plus les deux thèmes.
5. **Grand ménage** (tag de sauvegarde `sauvegarde-avant-menage` posé avant). Les fichiers repartent avec `git checkout sauvegarde-avant-menage -- <chemin>`.

   Supprimé du dépôt (40 fichiers) :
   - `docs/front/` en entier (documents de travail de la refonte, pages avant/après) ;
   - `e2e/audit-front/` et `e2e/outils-front/` (captures, veille et outils du labo) ;
   - anciens documents : `docs/procedure-fusion-v1.1.md`, `docs/RAPPORT-PORTABILITE.md`, `docs/migrations-base-vierge.txt` ;
   - `scripts/comparer-versions.ps1` (comparaison avec `_CreaSelf_main`) et le journal `e2e-04.log` ;
   - images jamais utilisées : `CookieGif.mp4`, `facebook.svg`, `google.svg`, `hero.svg`, `asset/images/home/*`, `asset/images/quisommesnous/*` ;
   - la commande `app:test-email` (envoyait à test@example.com ; remplacée par `mailer:test`) ;
   - les dépendances npm `bootstrap` et `@popperjs/core`, plus utilisées par le site.

   Le labo (routes, contrôleurs, gabarits) n'était déjà plus dans `main`. Le dossier `public/_labo/` (non suivi par Git) de votre dossier `_CreaSelf` est supprimé.

   Gardé :
   - tout ce qui fait tourner le site, migrations, `sources-images/`, `README.md`, `.env.example`, Docker, tests et CI ;
   - `docs/` : `MISE-EN-LIGNE`, `MISE-A-JOUR-PRODUCTION`, `INSTALLATION-NOUVEAU-CLIENT` (mis à jour : le guide PDF est hors de Git, le dépôt garde sa liste), `regles-metier`, `securite`, `colonnes-inutilisees` (décision en attente), `grille-tests-paiement`, `IPHONE-SAFARI`, ce rapport ;
   - `perline-email-480.png` (un test vérifie sa présence).

   Dossiers en double : voir la section 7.
6. **Guide de la marque blanche** : `C:\Users\Dany1\Documents\Guides-Perline\Perline - Guide marque blanche.pdf` (20 pages). Le guide :
   - a un sommaire, 13 chapitres, des étapes numérotées, des captures, des encadrés « Attention » et un lexique ;
   - a sa source modifiable dans `source\guide-marque-blanche.html` (images dans `source\images\`) ;
   - se régénère avec `node "C:\Users\Dany1\Documents\Guides-Perline\source\generer-pdf.mjs"`.
7. **README vitrine** pour GitHub : présentation, captures (`docs/vitrine/`), fonctionnalités, technologies, lancement Docker en une commande, tests.

**Stripe en local** : votre site du port 8000 avait encore l'ancien secret de webhook (celui qui faisait refuser les paiements sur 8021). Je lui ai mis le nouveau. Votre ancien fichier est sauvegardé dans `_CreaSelf\var\env.local.avant-finitions.bak`.

## 7. Questions et décisions qui vous reviennent

1. **Licence** : le fichier `LICENSE` est celui du squelette Symfony (« Copyright (c) Fabien Potencier »). Il ne correspond pas à votre projet. Avant de publier sur GitHub, choisir une licence (par exemple « tous droits réservés » pour un portfolio, ou MIT) ; je n'y ai pas touché.
2. **Ce rapport** (`docs/RAPPORT-ACCELERE.md`) est dans le dépôt : le garder, ou le retirer avant la publication sur GitHub ?
3. **Dossier `_CreaSelf_integration`** : pas supprimé, votre serveur du port 8001 tourne dedans (je ne peux pas l'arrêter). Pour finir :
   - fermer ce serveur ;
   - puis, dans `C:\Users\Dany1\_CreaSelf` : `git worktree remove ..\_CreaSelf_integration`.
4. **Colonnes inutilisées** (`box.stock`, `produit.disponible`) : migration toujours préparée, non jouée (`docs/colonnes-inutilisees.md`).
5. **Données des tests automatiques** : les boxes de test gardent leurs anciennes compositions (5 ou 6 cookies). Seules la démonstration et votre base locale sont à 12. À aligner plus tard si vous le souhaitez (il faudrait revoir les attentes de quelques tests).
6. **Lancement Docker en une commande** (README) : il reprend les étapes testées au chapitre portabilité, mais je ne l'ai pas relancé ici (il occuperait les ports 80 et 443 de votre PC).

## 8. Mise en ligne : étapes à faire ensemble

1. Créer **votre** compte administrateur : inscription sur le site, confirmation de l'e-mail, puis `php bin/console app:promote-admin <votre e-mail>`.
2. Supprimer le compte **`admin@creaself.com`**, après avoir vérifié que votre compte fonctionne.
3. **Nouveau mot de passe de la base de données** (MySQL) : `openssl rand -hex 32`, dans `.env` du serveur, et changement dans MySQL.
4. **Nouvelle clé Stripe** : révoquer l'ancienne clé secrète dans le tableau de bord Stripe, en créer une, la mettre dans `.env` ; nouveau secret de webhook pour le serveur.
5. **Passage au nouveau serveur** : guide « Perline - Changer de serveur.pdf » (sauvegarde de l'ancien, restauration, bascule du domaine, arrêt de l'ancien).
6. **Envoi sur GitHub** (`git push`, avec les tags), une fois la licence choisie et la question du rapport tranchée.

## 9. Tests finaux et fusion des finitions

- PHPUnit 571 tests OK ; PHPStan sans erreur.
- Suite E2E complète : **195 / 195**, dont les 18 tests visuels (24,6 min).
- `chapitre/finitions` fusionnée dans `main`.
  - Tag avant : `sauvegarde-main-avant-finitions`.
  - Tag après : `v2.1-finitions`.
  - Rien n'est poussé.
