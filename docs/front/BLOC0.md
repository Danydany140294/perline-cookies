# Bloc 0 : corrections évidentes (branche `front/bloc0-corrections`)

Aucun choix de design dans ce bloc : le rendu des pages est **identique**, seul ce qui est invisible ou cassé change. **Rien n'est fusionné ni poussé** : j'attends ton « validé ».

## Comment comparer (deux versions côte à côte)
| Adresse | Contenu |
|---|---|
| **http://127.0.0.1:8000** | **version actuelle** (`main`), dans une copie de travail séparée `C:\Users\Dany1\_CreaSelf_main` (créée avec `git worktree`) |
| **http://127.0.0.1:8001** | **nouvelle version** (la branche `front/bloc0-corrections`, dossier `C:\Users\Dany1\_CreaSelf`) |

- Les deux utilisent **la même base de développement** : un compte ou une commande créés d'un côté existent de l'autre. Comptes de test habituels (`admin@creaself.com`, tes clients de test).
- Les deux serveurs sont déjà démarrés. Pour les relancer ou les arrêter : `powershell -File scripts/comparer-versions.ps1` (démarre) / `powershell -File scripts/comparer-versions.ps1 -Arreter` (arrête).
- ⚠ Ton serveur habituel `symfony serve` occupait le port 8000 (et servait le dossier du projet, donc la branche) : **je l'ai arrêté** pour que 8000 montre vraiment `main`. Pour le retrouver : `symfony serve` dans le dossier du projet, après avoir arrêté les deux serveurs ci-dessus.
- Les tests de bout en bout utilisent aussi le port 8001 : j'arrête les serveurs avant de les lancer et je les redémarre après.
- Galerie avant / après (captures ordinateur et mobile, scores Lighthouse) : **ouvre `docs/front/bloc0-avant-apres.html`** dans ton navigateur.

## Ce que le bloc contient (un commit par étape)
1. **Images : priorité n° 1.** Chaque photo existe maintenant en **AVIF et WebP**, à plusieurs largeurs (320, 480, 640, 960, 1024 ou 1280 px selon la source), **jamais agrandies ni déformées** (les proportions sont conservées, la largeur d'origine est elle-même une variante). Les gabarits utilisent `{{ image(...) }}` (balise `<picture>` + `srcset` + dimensions réelles : plus de saut de mise en page) ; la photo principale de l'accueil, du carrousel et de la page des boxes est chargée en priorité, les autres au défilement. **Les originaux ne sont plus dans `public/`** : ils sont dans `sources-images/` (le site ne les sert plus). Commande pour (re)générer : `php bin/console app:images:optimiser [--forcer]`. À l'envoi d'une image depuis l'administration (cookie ou box), les variantes sont créées automatiquement. Les 5 faux `.jpg` (PNG en réalité) sont renommés `.png` dans les sources ; le nom enregistré en base ne change pas (aucune migration).
2. **Administration en français** (langue par défaut `fr`, libellés des entités, titre « Administration · Perline Cookies », « Tableau de bord »).
3. **Titres « LOGIX » et logo cassé** (`perline.jpg` introuvable) : corrigés sur l'inscription et les pages de mot de passe (titres avec le nom de la boutique, logo en image responsive).
4. **Bandeau défilant « en cours de développement »** (écrit en dur, rouge sur noir) **supprimé** : il ne dépendait pas du paramètre. Il reste **un seul** bandeau, « Version de démonstration », piloté par `mode_demo` (CSS mort retiré).
5. **Liens morts « Moyens de paiement »** retirés (menu mobile, menu déroulant du compte, liste des onglets).
6. **Pastilles de paiement en emoji** (dont un « P » évoquant PayPal) remplacées par « Paiement sécurisé par carte bancaire (Stripe) » ; la page panier n'appelle plus `via.placeholder.com` (service tiers).
7. **Avatars des utilisateurs retirés de Git** (données personnelles) et ignorés par `.gitignore` ; les fichiers restent sur ton disque.
8. **Méta-descriptions** (paramètre « Description courte du site », modifiable dans l'administration), **favicon et icônes d'application** (cookie du logo : à valider), **image d'aperçu au partage 1200 × 630** (photo d'accueil + logo), manifeste, balises Open Graph / Twitter, pages privées (panier, paiement, compte, connexion) en `noindex`. Script : `php scripts/generer-icones.php`.
9. **Menu mobile** : fermé, il élargissait la page de 390 à **624 px** sur mobile (il était rangé hors écran à droite) ; c'était la vraie cause du débordement de la box personnalisable (modale coupée, page « zoomée en arrière » sur iPhone). Corrigé par un rognage (`clip-path`) et `visibility: hidden` : la page fait 390 px sur toutes les pages publiques.
10. **Correctif lié** : l'administration d'un cookie ou d'une box n'efface plus l'image quand on n'envoie pas de nouveau fichier (l'original n'étant plus dans `public/`, le formulaire d'EasyAdmin envoyait une valeur vide ; trouvé par les tests).

## Résultats mesurés (Lighthouse sur le serveur de développement)
Voir le tableau complet et les captures dans `docs/front/bloc0-avant-apres.html`.

| Page (mobile) | Poids avant → après | LCP simulé avant → après | Performance avant → après | SEO avant → après |
|---|---|---|---|---|
| Accueil | 9,9 → **2,1 Mo** | 39 s → 4,4 s | 61 → 76 | 91 → 100 |
| Produits | 7,7 → **1,0 Mo** | 33 s → 3,2 s | 71 → 87 | 91 → 100 |
| Box | 15,6 → **1,2 Mo** | 50 s → 5,8 s | 67 → 71 | 91 → 100 |

Accessibilité 86-96 → 87-96 ; bonnes pratiques 93-96 → 96-100. SEO 63 (panier) et 54 (connexion) = voulu : ces pages sont volontairement « noindex ». Le reste du score de performance vient du serveur de développement (pas de compression ni de cache HTTP) et de Tailwind/polices/icônes tiers (blocs suivants) ; la vidéo de l'accueil (5,9 Mo) n'est pas touchée (options dans `PHASE3-VEILLE.md`, §9).

## Tests
- Unitaires : **374 verts** (+9 : images responsives, etc.) ; PHPStan : propre ; `composer audit` : 0 avis.
- Tests de bout en bout : **139 verts** (suite complète).
- Migration : **aucune**.

## Liste de vérifications pour ton iPhone (Safari) : à faire sur http://IP-de-ton-PC:8001 ou après mise en ligne
(Pour tester depuis le téléphone avant la mise en ligne : lancer `php -S 0.0.0.0:8001 -t public` dans le dossier du projet, ouvrir `http://<adresse IP du PC>:8001` sur le même Wi-Fi ; le pare-feu Windows peut demander l'autorisation.)
1. Accueil : la page ne se « dézoome » pas et ne défile pas latéralement ; les photos s'affichent nettes et sans flash blanc.
2. Menu burger : s'ouvre à droite, se ferme au deuxième appui, rien ne dépasse à droite quand il est fermé.
3. Page « Nos cookies » : les cartes, le carrousel et les badges s'affichent correctement ; faire défiler : les photos apparaissent sans saut de mise en page.
4. Page « Nos box » puis **« Composer ma box »** : la fenêtre tient dans l'écran, les photos des cookies s'affichent, on peut fermer.
5. Panier (icône) : la modale tient dans l'écran.
6. Onglet de Safari : l'icône du site apparaît ; « Partager » → « Ajouter à l'écran d'accueil » : l'icône est un cookie.
7. Envoyer le lien du site par Messages ou WhatsApp : l'aperçu montre l'image, le titre et la description.

## Retour arrière
- **Avant fusion (rien n'est sur `main`)** : abandonner = ne rien faire, ou `git checkout main` puis `git branch -D front/bloc0-corrections`. Aucune donnée n'est touchée (pas de migration).
- **Après fusion** : je pose un tag de sauvegarde `sauvegarde-main-avant-v1.13` juste avant. Pour revenir : `git revert -m 1 <commit de fusion>` (propre, sans réécrire l'historique) ou, en local seulement, `git reset --hard sauvegarde-main-avant-v1.13`. Les images d'origine restent dans `sources-images/` : rien n'est perdu.

## Questions pour toi (bloc 0)
1. **Bandeau défilant supprimé** : OK de ne garder que le bandeau « Version de démonstration » (paramétré) ? (Je l'ai supposé : les deux disaient la même chose.)
2. **Favicon** : un fragment du cookie du logo (zone recadrée du logo). Tu préfères le logo entier (peu lisible en petit) ou une autre zone ?
3. **Image d'aperçu au partage** : photo d'accueil + logo sur voile crème. Satisfaisant, ou autre composition ?
4. **Textes des méta-descriptions** (accueil : « Cookies artisanaux faits à la main, à l'unité ou en box. Livraison en France métropolitaine ou retrait sur place. ») : à relire.
5. **Qualité des images** : WebP 82, AVIF 52 (visuellement identiques aux originaux sur mes essais). Veux-tu que je te montre un cookie en qualité maximale à côté ?
6. **Serveur 8000** : j'ai arrêté ton `symfony serve` pour libérer le port : OK ?
