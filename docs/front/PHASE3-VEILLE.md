# Chapitre front, phase 3 : veille design (novembre 2026)

Cadre : tes décisions de la phase 2 (ambiance « gourmand et chaleureux + ludique et moderne, jamais enfantin », palette historique, CSS maison à variables, boutique claire / admin clair + sombre, animations discrètes, une vraie fiche produit, modale panier conservée, un seul système de notifications, tout hébergé sur le serveur).

**Règles de cette veille**
- **Chaque lien a été ouvert par un navigateur automatisé le 18 novembre 2026** (code HTTP, titre de page et capture : fichier indiqué). Les liens qui répondaient 404 ou 403 ont été écartés (MDN en français, web.dev « efficient-animated-content », Saleor demo `/dashboard/`, AdminKit `/demo/`, Land-book). Je n'invente aucune page.
- **Captures** : dans `docs/front/veille/` (ignorées par Git, droits d'auteur des sites tiers : usage privé pour te montrer). **Galerie** : ouvre `docs/front/veille.html` dans ton navigateur ; les noms de fichier ci-dessous y sont cliquables.
- On **s'inspire**, on ne copie jamais le design ni la marque d'un site. Les sites de poissons en conserve, de chaussures ou de cosmétiques sont cités pour un **mécanisme** (une barre, une fiche, un panneau), pas pour leur style.
- « Où cliquer » = ce que tu fais sur la vraie page pour voir l'élément. Si l'effet est animé et que je n'ai pas pu le déclencher automatiquement, je le dis.
- Compatibilité : données de caniuse.com relevées le 18 novembre 2026 (captures `tech-caniuse-*`), Safari iPhone = « Safari on iOS ».

---

## 1. Ambiance, identité et structure

### 1.1 Page d'accueil : gourmand, chaleureux, moderne
| | Option | Lien exact (vérifié) | Capture | Ce qu'on voit / où regarder | Pour Perline |
|---|---|---|---|---|---|
| A | **Ben's Cookies** : accueil entièrement tourné vers le produit, cookies « posés » autour du titre | https://www.benscookies.com/ | `ecom-bens-bureau.png`, `-mobile.png` | Le héros : photos détourées de cookies réels autour d'un titre court et de 2 boutons (plein / contour). Défiler : la flèche en bas mène à la suite. | Très gourmand, mais la photo détourée suppose des photos sur fond uniforme (voir le guide de prise de vue). Peu de réassurance visible. |
| B | **Fishwife** : accueil coloré et vivant, cartes crème arrondies sur grandes images, boutons-pilules jaunes | https://eatfishwife.com/ | `ecom-fishwife-bureau.png` | La barre d'annonce défilante en haut (flèches), le bloc crème arrondi superposé à l'image, la pilule « Shop Fishwife ». | C'est le plus proche de « ludique et coloré sans être enfantin » : couleur d'accent chaude, typographie serif expressive, beaucoup d'air. |
| C | **Ladurée** : premium, sobre, très photographique | https://www.laduree.fr/ | `ecom-laduree-bureau.png` | Barre d'annonce « livraison offerte dès 75 € » avec croix, logo centré entre deux groupes de liens, héros plein écran. | Trop « maison de luxe » pour Perline, mais **l'organisation de la navbar** (logo au centre, liens à gauche et à droite, un seul niveau) est exactement la structure que tu veux garder. |

Recommandation : **B pour l'esprit** (couleur d'accent chaude, arrondis, pilules, serif) avec **la rigueur de C** pour la navbar.

### 1.2 Navbar ordinateur (logo centré conservé) + option « se réduit au défilement »
| | Option | Lien | Capture | Où regarder | Effet / difficulté |
|---|---|---|---|---|---|
| A | **Navbar fixe, deux niveaux compacts** : logo centré au-dessus des liens (ta structure actuelle), liens en capitales fines, état actif souligné, bouton Panier en pilule | (maquette Perline en phase 4) | — | — | Facile. Aucun JS. Accessible (liens natifs). |
| B | **Navbar qui se réduit au défilement** : le grand logo disparaît, la barre de liens reste en haut, compacte | Exemple de comportement proche : **Allbirds** https://www.allbirds.com/ | `nav-defilement-allbirds.png` (après avoir défilé de 700 px) | Ouvrir la page, **faire défiler vers le bas** : le bandeau d'annonce et le logo laissent la place à une barre flottante en pilule (liens + recherche + panier). | Moyen : ~15 lignes de JS (ajout d'une classe au défilement) ou animation CSS pilotée par le défilement ; **repli** sans JS = barre normale. Gagne 120 px de hauteur utile. |
| C | **Logo centré entre deux groupes de liens** (une seule ligne) | **Ladurée** https://www.laduree.fr/ | `ecom-laduree-bureau.png` | Haut de page : « E-Shop, Nos boutiques… » | Facile, mais change la structure (tu veux la garder). |

Recommandation : A par défaut ; **B en option** (je la montre côte à côte dans le labo, avec le logo qui se réduit en douceur et reste centré).

### 1.3 Mobile : menu du haut + barre fixe du bas
| | Option | Lien | Capture | Où regarder | Remarques |
|---|---|---|---|---|---|
| A | **Airbnb (site mobile)** : barre du bas à 3 entrées (Explorer, Favoris, Connexion) icône + texte, l'entrée active en couleur de marque ; recherche en pilule en haut | https://www.airbnb.fr/ (ouvrir sur téléphone ou en mode mobile du navigateur) | `mob-airbnb-mobile.png` | Bas de l'écran : la barre reste fixe pendant le défilement. Haut : « Commencer ma recherche ». | Référence claire de l'équilibre « recherche en haut / navigation en bas ». |
| B | **YouTube (site mobile)** : barre du bas, icône + libellé court, en-tête avec recherche à droite | https://m.youtube.com/ | `mob-youtube-mobile.png` | Bas de l'écran : « Accueil, Shorts, Vous » (visible derrière la fenêtre de consentement) ; en haut : logo et loupe de recherche. | Même découpage « recherche en haut / navigation en bas ». **5 entrées sont mon plafond de lisibilité** : Accueil, Cookies, Boxes, Panier, Compte y tient pile (c'est un choix de ma part, pas une règle de YouTube). |

Points techniques : barre fixe en bas = `position: fixed` + `padding-bottom: env(safe-area-inset-bottom)` (zone du geste d'accueil de l'iPhone), cibles tactiles ≥ 48 px, badge de compteur sur l'icône Panier, état actif non signalé par la couleur seule (soulignement ou pastille). Compatible Safari iPhone. Le menu du haut garde : recherche, contact, informations légales, connexion.

### 1.4 Bandeau « Version de démonstration » et bandeau d'information (cookies)
Références pour une **barre d'annonce discrète** : Ladurée (https://www.laduree.fr/, `ecom-laduree-bureau.png`, fond crème, croix de fermeture), Fishwife (`ecom-fishwife-bureau.png`, flèches pour plusieurs messages). Proposition : une seule barre fine en tête, couleur de marque, fermable par la croix (retenue pour la session), pilotée par `mode_demo` ; bandeau « J'ai compris » en bas, carte arrondie, sans fond plein écran.

---

## 2. Boutons, liens et états
| | Option | Lien | Capture | Où regarder |
|---|---|---|---|---|
| A | **Pilule pleine + secondaire à contour fin** : Fishwife | https://eatfishwife.com/ | `ecom-fishwife-bureau.png` | « Shop Fishwife » (pilule jaune), barre de navigation en pilules à contour. |
| B | **Rectangle franc + variante contour** : Ben's Cookies | https://www.benscookies.com/ | `ecom-bens-bureau.png` | « Shop Cookies » (plein) et « Our Flavours » (contour). |
| C | **Système de composants documenté** (états survol, focus, désactivé, chargement) : Material Design 3, boutons | https://m3.material.io/components/buttons/overview | `btn-m3-bureau.png` | Faire défiler : les 5 types et leurs états ; clic sur les exemples pour voir l'ondulation d'appui. |

**Hiérarchie de trois boutons empilés sur mobile** (plein / contour / gris discret) : Pinterest (site mobile) https://www.pinterest.fr/ , `mob-pinterest-mobile.png`, section « Créez la vie que vous aimez » : « Continuer avec votre e-mail » (pilule pleine), « Continuer avec Google » (contour fin), « J'ai déjà un compte » (gris discret) : exactement la hiérarchie principal / secondaire / discret que tu veux. (La page affiche aussi une fenêtre de connexion en surimpression : à ne pas imiter.)

Tes décisions (pilule, couleur unie, contour fin, dégradé ponctuel) correspondent à **A**. États à livrer pour chaque bouton : repos, survol (légère élévation ou assombrissement), **focus clavier visible (anneau 3 px, contraste ≥ 3:1)**, appui, désactivé (jamais seulement grisé : texte « Indisponible »), chargement (roue + texte « Ajout… »). Coût : nul (CSS). Compatible partout.

---

## 3. Notifications, retours et modales

### 3.1 Toasts (ajout / suppression d'un produit du panier)
| | Option | Lien | Capture | Où cliquer | Effet |
|---|---|---|---|---|---|
| A | **Sonner** (bibliothèque de toasts de référence) | https://sonner.emilkowal.ski/ | `toast-sonner-success.png`, `toast-sonner-error.png`, `toast-sonner-action.png` | Section « Types » : cliquer **Success**, **Error**, **Action** ; section « Position » : **top-center** (mobile) et **top-right** (ordinateur) ; **Expand** pour l'empilement. | Carte blanche arrondie, icône colorée, texte court, entrée glissée de 200 ms, disparition automatique, empilement doux. Très lisible. |
| B | **Radix Toast** (primitive accessible) | https://www.radix-ui.com/primitives/docs/components/toast | `notif-radix-toast-bureau.png` | Bouton de l'exemple « Add to calendar ». | Même principe ; documentation d'accessibilité complète (`aria-live`, pause au survol et au focus, geste de balayage sur mobile). |

Nous **n'utiliserons pas ces bibliothèques** (elles viennent de React) : on reprend le **comportement** en JavaScript maison (≈ 60 lignes, zéro dépendance) : région `aria-live="polite"` unique, 1 toast par action, jamais pour un simple changement de quantité, durée 4 s avec pause au survol/focus, **en haut à droite sur ordinateur et en haut au centre sur mobile, sous la navbar et les bandeaux** (le conteneur se positionne avec une variable CSS `--hauteur-entete`), `prefers-reduced-motion` : apparition sans glissement. Compatible Safari iPhone (transforms et opacités uniquement).

### 3.2 Messages qui restent (erreurs, confirmations, formulaires invalides)
| | Option | Lien | Capture | Où regarder |
|---|---|---|---|---|
| A | **Bandeau de notification persistant** : GOV.UK | https://design-system.service.gov.uk/components/notification-banner/ | `notif-govuk-banner-bureau.png` | Les exemples « success » et « important » : un titre, un texte, une couleur + une icône + un libellé (jamais la couleur seule). |
| B | **Résumé d'erreurs de formulaire** : GOV.UK | https://design-system.service.gov.uk/components/error-summary/ | `notif-govuk-errors-bureau.png` | L'encadré « There is a problem » avec des liens vers chaque champ en erreur ; le focus y est placé à l'affichage. |

Recommandation : les deux, avec le style de la marque : bandeau dans la page (même composant pour « stock insuffisant », « adresse enregistrée », « mot de passe modifié »), résumé d'erreurs + message sous chaque champ pour les formulaires.

### 3.3 Fenêtres modales et confirmations (remplacent les `confirm()` natifs)
| | Option | Lien | Capture | Où regarder |
|---|---|---|---|---|
| A | **Radix Dialog** | https://www.radix-ui.com/primitives/docs/components/dialog | `modal-radix-dialog-bureau.png` | Exemple « Edit profile » : ouverture, piège du focus, fermeture par Échap, retour du focus au bouton. |
| B | **Material 3 : boîtes de dialogue** | https://m3.material.io/components/dialogs/overview | `modal-m3-bureau.png` | Variantes « Basic » (confirmation) et « Full-screen » (mobile). |

Technique : l'élément HTML natif `<dialog>` (modal, piège du focus et Échap fournis par le navigateur) : supporté sur tous les navigateurs courants, Safari iPhone compris (voir `tech-caniuse-dialog-bureau.png`) ; on le stylise (fond flouté discret, coins arrondis). Confirmations : titre clair (« Supprimer cette adresse ? »), bouton danger à droite, « Annuler » à gauche, **focus initial sur « Annuler »**.

---

## 4. Catalogue, fiches produit, photos

### 4.1 Cartes dans les grilles (simples : photo, nom, prix, accès à la fiche)
| | Option | Lien | Capture | Où regarder |
|---|---|---|---|---|
| A | **Fishwife** : cartes crème à bordure fine, badge « Just dropped » **posé sur l'angle de la carte, hors de la photo** | https://eatfishwife.com/collections/all | `fishwife-liste-bureau.png`, `-mobile.png` | Les 4 premières cartes : badge bleu en haut à droite de la carte ; filtres en pilules au-dessus (« All Goods, Tinned Fish, Bundles… »). |
| B | **Allbirds** (page d'accueil, grille « Best sellers ») : cartes sans bordure à coins très arrondis, pastilles « Final sale / New » posées sur l'angle de la carte | https://www.allbirds.com/ | `nav-defilement-allbirds.png` | Faire défiler jusqu'à « BEST SELLERS » : pastilles arrondies sur l'angle supérieur gauche de chaque carte, flèches de carrousel à droite du titre. |
| C | **Tate's Bake Shop** (biscuits) : à ne PAS imiter pour la carte (trop d'informations : type, prix, bouton dans la carte) | https://www.tatesbakeshop.com/collections/all | `tates-liste-bureau.png` | Les cartes en couleur avec « Product type / Price / Add to cart » : c'est l'exemple de carte **trop chargée** que tu ne veux pas. |

**Photos rondes de Perline** : trois options à comparer en maquette : (1) garder le rond et déplacer le badge sur l'angle de la carte (comme A) ; (2) photo **carrée à angles arrondis** (comme B), plus de place pour des photos de cookies larges ; (3) rond conservé mais **plus grand et légèrement débordant** de la carte (effet « cookie posé »), le badge sous le nom. Je montrerai les 3 côte à côte.

### 4.2 Fiche produit détaillée
| | Option | Lien exact | Capture | Où regarder |
|---|---|---|---|---|
| A | **Glossier** : galerie d'images à droite, bloc d'achat à gauche (titre, variantes en boutons, prix dans le bouton), description repliable, informations clés en liste | https://www.glossier.com/fr-fr/products/glossier-you | `glossier-fiche-bureau.png`, `-mobile.png` | Les variantes « 100 ml / 50 ml / 8 ml », le bouton « Ajouter €127 » (prix + action), le lien « Show more », la rangée de vignettes. |
| B | **Allbirds** | https://www.allbirds.com/products/mens-tree-runner-nz-medium-grey | `allbirds-fiche-bureau.png` | Fil d'Ariane « Home / Mens » au-dessus de la photo ; carte blanche d'achat à droite ; **le bouton reste grisé « SELECT A SIZE » tant que le choix n'est pas fait** (exemple d'état désactivé qui explique pourquoi) ; mention « Free Shipping on Orders over $100 » sous le bouton. |
| C | **Graza** (produit alimentaire) | https://www.graza.co/products/duo-glass | `graza-fiche-bureau.png` | Grande photo à gauche + vignettes rondes, bloc d'achat à droite avec choix du format en grosses tuiles. **À ne pas reprendre** : paliers de remise « quantité » et « abonnement » qui poussent à acheter plus (tu exclus toute poussée artificielle). |
| D | **Milk Bar** (pâtisserie) | https://milkbarstore.com/products/digital-gift-card | `milkbar-fiche-bureau.png` | Structure d'une fiche pâtisserie. |

Pour Perline, la fiche contient : **grande photo** (+ vignettes si plusieurs), nom, prix, description, **quantité**, **Ajouter au panier**, puis des **sections repliables sans JavaScript** (`<details>`) : **Ingrédients**, **Allergènes (visibles sans clic)**, **Poids**, **Conservation**, **Composition** pour une box. Toute donnée absente affiche « information à venir ». Un fil d'Ariane (Accueil > Cookies > nom) et des liens « cookie précédent / suivant » aident la navigation.

### 4.3 Allergènes bien visibles
Référence de principe (aucun site vérifié ne le fait de façon exemplaire : à valider en maquette) : pastilles courtes sous le prix, une pastille par allergène (« Gluten », « Lait », « Fruits à coque ») avec un libellé texte (jamais une icône seule) et un encadré distinct « Contient » ; sur la page de paiement, le même rendu par article. Contraste ≥ 4,5:1.

### 4.4 Photos et prise de vue
Références visuelles de photos de cookies sur fond uniforme : https://www.benscookies.com/ (`ecom-bens-bureau.png`, détourage régulier), https://levainbakery.com/ (`ecom-levain-bureau.png`), https://crumblcookies.com/ (`ecom-crumbl-bureau.png`, fond uni et cadrage identique pour tous les produits). Le **guide de prise de vue** (fond, lumière, angle, cadrage) sera livré avec la mise en œuvre (phase 5) : fond uni crème, lumière douce latérale, cookie vu à 30° ou de dessus, même distance, marges de 10 %, format carré 2000 px, fichier sans compression excessive.

---

## 5. Panier, tunnel de commande, inscription

### 5.1 Modale panier (conservée) : quantités, suppression, totaux
| | Option | Lien | Capture | Où regarder |
|---|---|---|---|---|
| A | **Panneau panier après ajout** : Tate's Bake Shop | https://www.tatesbakeshop.com/products/fall-favorites-basket | `tates-ajout-bureau.png` | Sur la page produit, **cliquer « Add to cart »** : le panneau s'ouvre (fond assombri, croix de fermeture) avec le récapitulatif. (Je n'ai pu capturer qu'une partie du panneau ; ce n'est qu'un exemple de mécanisme.) |
| B | Glossier : le panier se consulte via « PANIER (0) » en haut à droite | https://www.glossier.com/fr-fr/products/glossier-you | `glossier-fiche-bureau.png` | Compteur dans la navbar, texte plutôt qu'une icône seule. |

Pour la modale de Perline (maquette en phase 4) : deux colonnes sur ordinateur (articles / résumé), **plein écran sur mobile**, boutons − / + de 44 px avec saisie directe, « Retirer » discret (avec toast d'annulation possible), total qui se met à jour sans rechargement, **estimation de livraison**, barre de progression vers la livraison offerte avec un texte neutre (« Plus que 12 € pour la livraison offerte ») sans poussée artificielle, lien « Continuer mes achats » aussi visible que « Passer au paiement ».

### 5.2 Inscription fluide dans le tunnel (étape « Mes informations »)
Principe vérifié par la recherche : demander **le minimum de champs** et rendre l'**inscription simple** plutôt que de la cacher.
- https://baymard.com/blog/checkout-flow-average-form-fields (`ux-baymard-checkout-bureau.png`) : trop de champs nuisent à la conversion ; supprimer ou regrouper.
- https://baymard.com/blog/make-guest-checkout-prominent (`ux-baymard-guest-bureau.png`) : l'achat sans compte doit être visible. **Tu as décidé : compte obligatoire** ; on garde donc le principe mais on le rend **sans friction** : à l'étape « Mes informations », e-mail + mot de passe + nom (+ téléphone facultatif) dans la même page que l'adresse, une seule validation, e-mail de confirmation envoyé en arrière-plan (la commande n'est payable qu'après confirmation : message clair avec renvoi du lien).

Étapes en haut de page (Panier > Mes informations > Livraison > Paiement) : indicateur de progression numéroté, étape active en couleur **et** en gras, retour possible. Je te montrerai 2 présentations en maquette : (1) une page unique en accordéon ; (2) 3 écrans successifs.

---

## 6. Recherche et filtres (catalogue qui grandit)
| | Option | Lien | Capture | Où cliquer |
|---|---|---|---|---|
| A | **Filtres en pilules au-dessus de la grille** : Fishwife | https://eatfishwife.com/collections/all | `fishwife-liste-bureau.png` | La rangée « All Goods · Tinned Fish · Caviar · Bundles · Merch… » : un clic filtre. Mobile : défilement horizontal. |
| B | **Recherche en pilule en haut + filtres** : Airbnb (mobile) | https://www.airbnb.fr/ | `mob-airbnb-mobile.png` | Champ « Commencer ma recherche » ; rangée d'icônes-filtres sous le champ. |
| C | **Recherche + filtres latéraux repliables** : Tate's Bake Shop | https://www.tatesbakeshop.com/collections/all | `tates-liste-bureau.png` | Colonne de gauche : champ « SEARCH », puis groupes repliables « PRODUCT LINE » (cases à cocher : Bakery Items, Cookies, Gifting, Merch), « FLAVOR », « DIETARY CONSIDERATION », « BASKET CONTENTS » : cliquer sur un titre pour déplier. |

Proposition : **champ de recherche** (nom, mots-clés, allergènes), **pilules de catégorie** (Tous, Cookies, Boxes, Nouveautés) et un panneau « Filtres » (prix, allergènes à exclure, disponibilité) en **tiroir bas** sur mobile ; filtres dans l'URL (partageables) ; fonctionne sans JavaScript (formulaire GET) puis améliorée. Les catégories et filtres supposent les nouvelles données (voir le document des champs à ajouter).

---

## 7. Typographie (hébergée sur le serveur)
Titres : **Playfair Display** reste la référence (déjà utilisée) ; alternatives à comparer :
| | Police | Spécimen (vérifié) | Capture | Caractère |
|---|---|---|---|---|
| T1 | **Playfair Display** | https://fonts.google.com/specimen/Playfair+Display | `font-playfair-bureau.png` | Serif de contraste élevé, élégant, déjà au cœur de ton identité. |
| T2 | **Fraunces** | https://fonts.google.com/specimen/Fraunces | `font-fraunces-bureau.png` | Serif « douce » et chaleureuse, axes variables (arrondi, « wonk ») : plus de personnalité, plus gourmand. |
| T3 | **DM Serif Display** | https://fonts.google.com/specimen/DM+Serif+Display | `font-dmserif-bureau.png` | Serif d'affichage plus massive, très lisible en grand. |
Texte courant (lisible, moderne) :
| | Police | Spécimen | Capture | Caractère |
|---|---|---|---|---|
| B1 | **Inter** | https://fonts.google.com/specimen/Inter | `font-inter-bureau.png` | Neutre, excellente lisibilité à petite taille, déjà présente. |
| B2 | **DM Sans** | https://fonts.google.com/specimen/DM+Sans | `font-dmsans-bureau.png` | Géométrique, plus chaleureuse et arrondie. |
| B3 | **Plus Jakarta Sans** | https://fonts.google.com/specimen/Plus+Jakarta+Sans | `font-jakarta-bureau.png` | Moderne, légèrement plus expressive ; déjà utilisée dans le projet. |
Alternatives : https://fonts.google.com/specimen/Nunito+Sans (`font-nunito-bureau.png`, douce), https://fonts.google.com/specimen/Manrope (`font-manrope-bureau.png`, technique), https://fonts.google.com/specimen/Lora (`font-lora-bureau.png`, serif de texte). Je les montrerai **appliquées au vrai contenu Perline** dans le labo (Playfair+Inter, Fraunces+DM Sans, Playfair+Jakarta). Pacifico : conservée seulement pour 3 à 4 signatures (« Bonjour {prénom} ! », « Chaque bouchée est une promesse »). Hébergement : fichiers WOFF2 variables en sous-ensembles latin (≈ 30 à 60 Ko par famille), `font-display: swap`, préchargement de la police des titres. **Total visé : 3 familles maximum** (titre, texte, signature).

---

## 8. Animations et techniques modernes (avec repli)
| Technique | Lien | Capture | Compatibilité (caniuse, 18 nov. 2026) | Usage chez Perline | Repli |
|---|---|---|---|---|---|
| **View Transitions** (transition douce entre pages) | https://developer.mozilla.org/en-US/docs/Web/API/View_Transition_API ; caniuse https://caniuse.com/view-transitions | `tech-viewtransitions-en-bureau.png`, `tech-caniuse-vt-bureau.png` | Chrome 111+, Edge 111+, **Safari 18+ (iPhone iOS 18+)**, Firefox 144+ : ≈ 93 % des utilisateurs | Fondu de la photo produit entre la grille et la fiche, ajout au panier. | Navigation normale, sans transition (aucune perte). |
| **Animations pilotées par le défilement** (apparitions, navbar qui se réduit) | https://developer.chrome.com/docs/css-ui/scroll-driven-animations ; caniuse https://caniuse.com/mdn-css_properties_animation-timeline_scroll | `tech-scrolldriven-bureau.png`, `tech-caniuse-scroll-bureau.png` | Chrome 115+, Edge 115+, Firefox 159+, **Safari 26+ seulement** (iPhone iOS 26+) : ≈ 89 % | Apparition douce des sections. | `@supports (animation-timeline: scroll())` sinon une petite classe ajoutée par `IntersectionObserver` (supporté partout), ou aucune animation. |
| **Requêtes de conteneur** (cartes qui s'adaptent à leur colonne, utile pour des catalogues qui grandissent) | https://caniuse.com/css-container-queries | `tech-caniuse-cq-bureau.png` | Tous les navigateurs courants (Safari 16+, iOS 16+) | Cartes produit identiques dans la grille, le carrousel et la modale. | Mise en page par défaut (grille classique). |
| **`<dialog>` natif** | https://caniuse.com/dialog | `tech-caniuse-dialog-bureau.png` | Tous les navigateurs courants | Modales et confirmations. | — |
| **Thème sombre automatique** (`prefers-color-scheme`) | https://caniuse.com/prefers-color-scheme | `tech-caniuse-color-scheme-bureau.png` | Tous | Administration seulement. | Thème clair. |
| **Formats d'image AVIF / WebP** | https://caniuse.com/avif ; https://caniuse.com/webp | `tech-caniuse-avif-bureau.png`, `tech-caniuse-webp-bureau.png` | WebP : universel ; AVIF : Chrome, Firefox, Edge, **Safari 16+** | Déjà en place (Bloc 0) avec repli. | `<picture>` choisit le meilleur format. |
| **`font-display`** | https://caniuse.com/css-font-rendering-controls | `tech-caniuse-fontdisplay-bureau.png` | Tous | Polices hébergées sans texte invisible. | — |

Règle de sobriété : **aucune bibliothèque d'animation** (pas de GSAP ni d'AOS) : CSS + quelques lignes de JavaScript ; chaque animation < 300 ms, uniquement `transform` et `opacity` (pas de recalcul de mise en page) ; `prefers-reduced-motion: reduce` supprime les mouvements ; une information n'est jamais portée par une animation seule. Moment « expressif » : à l'ajout au panier, la miniature du cookie « vole » vers l'icône du panier (≈ 500 ms, CSS + Web Animations, **uniquement si le mouvement est autorisé**) et le compteur « rebondit » ; sinon le compteur change simplement.

---

## 9. Vidéo de l'accueil (5,9 Mo)
Constat : `CookieGif.mp4` pèse 5,9 Mo et se télécharge dès l'ouverture. Options :
| | Option | Référence | Gain | Effet |
|---|---|---|---|---|
| A | **Compression + chargement différé** : MP4 H.264 + WebM de ≤ 1 Mo (sans son), `preload="none"`, `poster` (image fixe légère), lecture déclenchée quand la vidéo entre dans l'écran, pas de lecture si « économie de données » ou mouvement réduit | https://web.dev/articles/lazy-loading-video (`video-lazy-bureau.png`) ; https://web.dev/articles/replace-gifs-with-videos (`video-replace-gifs-bureau.png`) | −85 % de poids, même rendu | Garde l'animation, charge à la demande. Safari iPhone : exige `muted playsinline`. |
| B | **Image fixe** (photo + bouton « Voir la fabrication ») qui ouvre la vidéo dans une modale à la demande | idem | −100 % au chargement | Plus simple, perd l'effet d'ambiance. |
| C | **Retirer la vidéo** | — | −100 % | À éviter si elle porte l'ambiance. |
Recommandation : **A** (puis B comme repli mobile « données limitées »).

---

## 10. Administration (direction artistique propre, clair + sombre, mobile et tablette)
| | Option | Lien exact (vérifié) | Capture | Où regarder / cliquer |
|---|---|---|---|---|
| A | **Tabler** (tableau de bord open source, démo en ligne) | https://preview.tabler.io/ | `admin-tabler-bureau.png`, `-mobile.png` | Tableau de bord : cartes de chiffres avec tendance (+ / −), mini-graphiques, répartition ; **bouton lune en haut à droite = thème sombre**. Page de connexion : https://preview.tabler.io/sign-in.html |
| B | **Filament** (administration pour Laravel : référence de qualité des listes, filtres, formulaires en sections) | https://filamentphp.com/ (présentation, captures) ; démo : https://demo.filamentphp.com/ (page de connexion) | `admin-filament-2-bureau.png`, `admin-filament-bureau.png` | Captures de tableaux filtrables, de formulaires en panneaux, du mode sombre. |
| C | **Linear** (SaaS reconnu : densité douce, sombre et clair, navigation par raccourcis) | https://linear.app/ | `admin-linear-bureau.png` | Les captures de l'interface en thème sombre sur la page d'accueil. |
| D | **Stripe** (tableaux de bord de paiement) | https://stripe.com/fr/payments | `admin-stripe-bureau.png` | Visuels du tableau de bord (chiffres, graphiques). Le vrai tableau de bord demande un compte. |
| E | **Shopify** (administration d'un commerçant) | https://www.shopify.com/fr | `admin-shopify-bureau.png` | Visuels du tableau de bord et de la liste de commandes. Le vrai accès demande un compte. |

Ce que je retiens pour l'administration de Perline (palette **différente de la boutique**, identique pour toutes les marques) : un **fond ardoise/bleu-gris doux** (clair : `#F4F6FA`, sombre : `#0F1624`), accent **bleu-vert « sauge »** (`#2F7F79`) pour les actions principales, ambre pour les alertes de stock, rouge doux pour les erreurs, vert pour « payée / livrée » ; barre latérale étroite avec icônes, **cartes de chiffres avec variation par rapport à la veille**, **graphiques simples (courbe de ventes sur 30 jours, barres par produit)** en SVG/Chart.js local (~60 Ko), listes avec **pastilles de statut** (couleur + texte), actions rapides au survol (changer le statut en un clic), **commandes à préparer en file** (page sur mesure), **stock en un coup d'œil** (page sur mesure), tableaux qui deviennent des **cartes empilées sur mobile**, bascule clair/sombre mémorisée. EasyAdmin le permet par variables CSS et gabarits (voir le rapport de la phase 1, §8). Compatibilité : `prefers-color-scheme` partout, Safari iPhone compris.

---

## 11. Galeries d'inspiration à consulter (sans capture de détail)
- https://www.awwwards.com/websites/e-commerce/ (`galerie-awwwards-bureau.png`) : sites e-commerce primés.
- https://godly.website/ (`galerie-godly-bureau.png`) : sélection de sites très soignés.
- Land-book (https://land-book.com/) refuse l'accès automatisé (403) : non vérifié, non retenu. Mobbin (applications mobiles) demande un compte : non utilisé ; les exemples mobiles ci-dessus viennent des sites mobiles d'Airbnb, YouTube et Pinterest, ouverts sans compte.

## 12. Ce que je n'ai pas pu vérifier
- Le **panier à l'intérieur d'une modale** chez un concurrent : je n'ai pas pu déclencher l'ajout au panier automatiquement sur la plupart des sites (boutons variables) ; seul Tate's a été capturé. Pour chaque comportement, je te donne la marche à suivre ; la maquette Perline montrera le mien.
- Le rendu **sur ton iPhone** : à valider par toi (liste de vérifications fournie avec la maquette).
- L'effet **« la miniature vole vers le panier »** : aucun site de référence vérifié ; c'est une proposition à valider en maquette.
