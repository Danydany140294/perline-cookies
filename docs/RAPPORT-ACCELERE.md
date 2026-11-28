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

| 13 | Réponses de Dany : case allergènes obligatoire, photos des boxes, symfony/workflow 6.4.* |  |  |
| 14 | Contactez-nous et pages légales |  |  |
| 15 | Panier en pleine page, sous-pages du compte |  | tests contact / panier adaptés |
| 16 | E-mails (couleur prune du labo) |  | tests des e-mails (45) |
| 17 | Administration sauge sur ardoise, clair / sombre |  |  |
| 18 | Plus de Tailwind ni de Font Awesome (gabarit, Docker, script du front) |  |  ; image Docker construite |

## Reprise du 28 novembre (vos réponses)

1. **Case « J'ai vérifié les allergènes » obligatoire** : contrôlée sur la page ET par le serveur (refus 400 si elle
   n'est pas cochée ; test unitaire ajouté).
2. **Photos des boxes** : Découverte, Gourmande, Prestige et Dessert ont la photo de votre dossier (démonstration et
   variantes régénérées dans votre dossier local). La Box Surprise garde sa photo. Remarque : votre base locale n'a
   **pas** de « Box Dessert » (elle n'existe que dans la démonstration) : je ne l'ai pas créée dans votre base.
3. Tuile « Nouveauté » à la place de « Allergènes » : déjà en place.
4. Phrase d'acceptation des CGV à l'inscription : déjà en place.
5.  : 6.4.0 → 6.4.51 ( : ), [37;41m                                    [39;49m
[37;41m  Command "audit" is not defined.  [39;49m
[37;41m                                    [39;49m

 [32mDo you want to run "audit" instead?  (yes/no)[39m [[33mno[39m]:
 >  toujours à 0.

**Contact** au nouveau design : mêmes champs, même envoi (jeton, champ piège, limite de débit), erreurs champ par
champ, coordonnées et réseaux lus dans les Paramètres. Défaut corrigé au passage : la page contenait deux .

**Administration** : EasyAdmin a déjà un sélecteur clair / sombre (menu de l'utilisateur, choix mémorisé) : le thème
remplace seulement ses variables (palette ardoise + sauge, contrastes AA). Les 12 statuts gardent un texte ET une
couleur ; EasyAdmin n'accepte que 8 couleurs de badge, donc certains statuts partagent une couleur (le texte les
distingue). La page  (lot 12) utilisait déjà cette palette, avec le mode sombre du système.

**À supprimer plus tard (proposition)** : les anciennes pages  (générées au début du projet, réservées aux
admins, en double avec EasyAdmin) affichent l'empreinte des mots de passe. Je ne les ai pas restylées.

## Tests

- PHPUnit : 564 tests verts, PHPStan sans erreur (à revérifier en fin de chapitre).
- E2E : voir la section « Suite complète » ci-dessous.

## Choix faits en route

- Rubrique « Nos cookies » de l'accueil : les cookies « à la une » d'abord, complétés par les autres cookies en vente.
- **Fiche produit : nouvelle adresse**  (sans migration ; une adresse au nom faux est
  redirigée). Les fiches sont dans le .
- **Paiement** : un visiteur crée son compte sur la page de paiement, puis paie ; une adresse se saisit sur la page.
- La page 500 est autonome (sans la barre du site, qui lit la base de données).
