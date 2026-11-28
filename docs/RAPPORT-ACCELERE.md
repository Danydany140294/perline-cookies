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
  - Ce piège concerne tout autre dossier de travail : voir « Questions en attente ».

## Questions en attente (décisions qui vous appartiennent)

1. **Box Dessert** : j'en ai fait une nouvelle box (prix et description inventés, marqués démonstration). Si elle
   devait remplacer « Box Prestige » ou « Box Surprise », dites-le.
2. Autres dossiers de travail (`_CreaSelf_integration`, `_CreaSelf_lots`, `_CreaSelf_lots2`) : non touchés ; ils
   seraient concernés par le même piège si on y intégrait `main`.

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

## 3. Phase 5 (branche `front/phase5`, dossier `_CreaSelf_phase5`)

Méthode : les feuilles du labo sont « aplaties » sur vos choix validés (les variantes non retenues disparaissent ;
la priorité des règles reste identique au labo). Les pages pas encore refaites gardent provisoirement leurs anciennes
feuilles ; une page refaite n'en charge plus aucune.

| # | Page | Commit | Tests |
|---|---|---|---|
| 1 | Socle (polices, jetons, boutons, CSS maison, scripts) + meilleures ventes et réseaux repris du labo | `252c45e`, `5358245` | unitaires |
| 2 | Barre de navigation et barre mobile (recherche sur les vrais cookies, menu compte, administration pour les admins) | `a43f198` | `BarreNavigationTest` |
| 3 | Pied de page (réseaux des Paramètres, liens réels) | `d0287df` | `PiedDePageTest` |
| 4 | Accueil (bento) branché sur les tuiles, les réglages, « à la une » et les nouveautés | `85d8f10` | `AccueilTest` |
| 5 | Liste des cookies (carrousel Swiper 14, filtres, rendu sans JavaScript) | `e89c5c8` | `ListeCookiesTest` |
| 6 | Fiche produit (nouvelle page `/produits/{id}/{nom}`, galerie, lot 4) | `df25702` | `FicheProduitTest` |
| 7 | Page des boxes et composeur (envoi réel au panier) | `50dd20a` | `BoxesTest`, E2E 02 |
| 8 | Modale panier (API du panier, feuille sur mobile) | `7ae51bd` | `ModalePanierTest`, E2E 01 |
| 9 | Paiement (accordéon, compte créé au paiement, adresse sur la page) | `e99a767` | `PaiementPageTest`, aide E2E |
| 10 | Espace client (onglets en grille 2 × 2 sur mobile, adresses au nouveau style) | `ce06ab9` | `EspaceClientTest` |
| 11 | Connexion, inscription, mot de passe oublié, lien de confirmation | `08c0189` | `ConnexionInscriptionTest` |
| 12 | FAQ et pages d'erreur (500 autonome, sans requête à la base) | `18882ba` | `FaqErreursTest` |

**PHPUnit : 557 tests verts au commit 11** (+ 3 tests au commit 12). PHPStan sans erreur au commit 9.

## ARRÊT : limite d'utilisation atteinte (28 novembre) — comment reprendre

Rien n'est poussé, rien sur Hetzner, aucun compte administrateur créé. Phase 5 **non fusionnée** (comme demandé).

**Reste à faire, dans l'ordre :**
1. **E-mails** : `main` contient déjà l'habillage du lot 11 ; comparer avec `/labo/emails` et ajuster si besoin.
2. **Administration** (sauge sur ardoise, clair/sombre, mobile) : partir de `templates/labo/admin*.html.twig` et
   `public/_labo/css/admin.css` (thème EasyAdmin), puis `/admin/mobile`.
3. **Pages hors labo encore sur l'ancien style (Tailwind compilé, local)** : contact, pages légales, `/panier` en
   pleine page, sous-pages du compte (détail d'une commande, mot de passe, e-mail, données). À refaire, puis retirer
   du gabarit le bloc `stylesheets` provisoire (Tailwind, Font Awesome, home.css).
4. **Suite E2E complète** sur `front/phase5` (`cd e2e && E2E_PORT=8011 npm run e2e`) : déjà adaptés : 01, 02, aide
   `cliquerSurPayer`. Probablement à adapter : 25 (`.badge-indisponible`, `#product-…`), 08 (`.trust-badges`),
   07/10/30 (balisage du paiement et des adresses).
5. **Page avant/après** (ancien `main` contre `front/phase5`, ordinateur et mobile) et lancer la phase 5 sur le port
   8001 (arrêter d'abord le serveur d'intégration qui l'occupe ; `php -S 127.0.0.1:8001 -t public` dans
   `_CreaSelf_phase5`). Aujourd'hui elle tourne sur **http://127.0.0.1:8021** (votre base de développement).

**Questions en attente (à vous) :** case « allergènes vérifiés » obligatoire ou non au paiement ; Box Dessert nouvelle
box ou remplaçante ; tuile nouveauté à la place de « Allergènes » ; inscription : simple phrase d'acceptation des CGV
(pas de case : le formulaire serveur n'a pas ce champ) ; `symfony/workflow` est figé en 6.4.0 dans `composer.json`
(avertissements PHP 8.4, aucune faille) : passer à `6.4.*` ?

Choix faits en route (à confirmer) :
- Tuile « nouveauté » : quand une vraie nouveauté existe, elle prend la place de la tuile « Allergènes ».
- Rubrique « Nos cookies » de l'accueil : les cookies « à la une » d'abord, complétés par les autres cookies en vente.
- **Fiche produit : nouvelle adresse** `/produits/{id}/{nom-du-cookie}` (sans migration : le nom est calculé ; une
  adresse au nom faux est redirigée). Les fiches sont ajoutées au `sitemap.xml`.
- **Paiement : changement de parcours** (prévu par le lot 3 et votre décision du 24 novembre) : un visiteur n'est plus
  renvoyé vers la connexion ; il crée son compte sur la page de paiement, puis paie. Une adresse se saisit sur la
  page de paiement (retour automatique au paiement). La case « J'ai vérifié les allergènes » de la maquette est
  affichée mais **ne bloque pas** le paiement : à vous de dire si elle doit être obligatoire.
- La page « panier en pleine page » (`/panier`) n'était pas dans le labo : elle reste accessible (lien en bas de la
  fenêtre du panier) ; elle est traitée avec les pages restantes.
