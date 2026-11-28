# Chapitre « portabilité » : rapport

Branche `chapitre/portabilite` (créée depuis `main` = `v1.17-email-retrait`), dossier de travail
`C:\Users\Dany1\_CreaSelf_portabilite`. **Rien n'est fusionné ni poussé. Le serveur Hetzner n'a pas été touché.**
Aucun compte administrateur n'a été créé.

## État : terminé, en attente de votre validation

| # | Demande | Fait | Vérifié par |
|---|---|---|---|
| 1 | Docker identique local / production | `Dockerfile`, `compose.yaml` : `web` (Caddy, HTTPS automatique), `app` (PHP-FPM 8.4), `worker` (e-mails), `taches` (tâches planifiées, Symfony Scheduler), `base` (MySQL 8.4, aucun port publié). Seul `.env` change. Outils de développement à part : `compose.dev.yaml` (Mailpit, phpMyAdmin) | site lancé dans Docker depuis un clone neuf ; toutes les pages répondent |
| 2 | Sauvegarde | `app:sauvegarde:creer` (chaque nuit à 3 h 30) : archive datée base + `public/uploads` + factures + fiche de contrôle, chiffrée (`age`), envoyée hors du serveur (`rclone` : S3, SFTP…), 14 jours + 8 dimanches gardés ; échec = alerte e-mail ; `bin/sauvegarder` à la main | sauvegarde réelle : 1,4 s, 22,6 Mo chiffrés, copie hors serveur simulée |
| 3 | Restauration | `git clone` + `.env` + archive dans `restauration/` + **`bin/restaurer <archive> [clé]`** : import, migrations, tableau de contrôle | **mesurée** (voir plus bas) ; données, montants et PDF identiques à l'octet |
| 4 | Démonstration | `app:demo:installer` : 15 cookies avec les nouvelles photos, 5 boxes, 8 clients `@exemple.fr`, 13 commandes à toutes les étapes **passées par les vrais services** (paiement simulé, stock, TVA, 12 factures + 1 avoir) ; refuse une base non vide ou le mode réel ; aucun e-mail ; aucun admin | installé dans Docker ; refus vérifié |
| 4 | Photos | 15 photos harmonisées : originaux gardés sans recompression (`sources-images/produits/*.jpg` : c'étaient des JPEG nommés `.png`), versions AVIF/WebP de 320 à 1024 px (≈ 10 à 20 Ko affichés au lieu de 500 Ko) | planche contact, page cookies |
| 4 | Oreo | « Cookie Cookies & Cream » partout (données, tests) ; plus aucune occurrence | recherche dans tout le code |
| 5 | Secrets | `.env.example` complet et commenté ; historique Git scanné (gitleaks, 290 commits) ; plus aucun mot de passe dans Git : les tests tirent leurs mots de passe au hasard à chaque lancement | scan + tests |
| 6 | Sans Internet | Tailwind compilé, Font Awesome, Swiper et 5 familles de polices Google copiés dans `public/vendor/` ; **seul Stripe.js reste externe** (Stripe interdit de le copier) | **30 captures avant/après identiques** (15 pages × ordinateur et mobile, < 0,2 % de pixels) ; 0 serveur extérieur contacté ; test qui bloque tout retour d'un CDN |
| 7 | Surveillance | `/sante` (200 ou 503) ; vérification toutes les 10 min (base, disque, âge de la sauvegarde, e-mails bloqués) ; alerte e-mail quand le site plante (une par heure au plus) ; tâche planifiée en échec = alerte | **panne de base simulée** : page 500, `/sante` 503, 3 alertes reçues |
| 7 | Limite de connexion | test automatique (5 essais, la 6e refusée, autre IP libre) ; vérifiée aussi à travers Caddy (vraie adresse du visiteur) ; `app:verifier-production` refuse une limite **désactivée (≤ 0) ou trop permissive (> 10)**, pas le fait qu'elle soit définie | tests |
| 7 | Référencement | `robots.txt` (démo : tout interdit ; réel : zones privées exclues + sitemap), `sitemap.xml`, données produits schema.org (prix, disponibilité, photo ; **jamais d'avis ni de note**), en-tête `noindex` en démonstration | tests + vérification dans Docker |
| 8 | Guide | `C:\Users\Dany1\Documents\Guides-Perline\Perline - Changer de serveur.pdf` (26 étapes numérotées, « en cas d'alerte », aide-mémoire, lexique) ; source modifiable à côté ; dans le projet : `README.md` court | relu en rendu |

En plus : `app:verifier-production` (liste de contrôle automatique : secrets, base, limites, e-mails, Stripe, domaine,
sauvegardes, comptes de test), `scripts/archive-ancien-serveur.sh` (première archive sur Hetzner, lecture seule),
`app:uploads:migrer` (déplace les photos de l'ancien emplacement).

## Mesures de la restauration

| Cas | Durée |
|---|---|
| Clone neuf + archive chiffrée, images déjà construites sur la machine | **31 s** (dont 2,2 s d'import) |
| Restauration de nouveau, avec `--remplacer` | 11 s |
| Archive « ancienne version » (base de développement MySQL 8.0 : 108 commandes, 144 photos) → MySQL 8.4 | 22 s |
| Construction complète des images sans aucun cache | 1 min 31 |
| **Estimation serveur neuf** (construction + téléchargement des images de base, non mesurable ici) | **≈ 3 min** |

Contrôle après restauration : 13 commandes, 13 factures, 8 comptes, 420,06 € au total, 56 lignes d'historique,
220 photos, **PDF des factures identiques à l'octet** (même empreinte).

## Tests

- PHPUnit : **532 tests verts** (dont 23 nouveaux) ; PHPStan : aucune erreur ; Twig, conteneur, `compose.yaml` : valides.
- Bout en bout (Playwright) : **170 / 170 verts** (détail à la fin de ce rapport).
- Captures : `docs/front/captures/portabilite/` (hors Git) : `avant/`, `apres/`, `demo/`, relevés `exterieurs-*.json`.

## Constats du scan des secrets (historique Git)

- Aucune clé Stripe (`sk_`, `whsec_`) dans l'historique.
- Un **ancien `APP_SECRET`** (développement, 2026) est dans l'historique (fichier `.env` suivi au début du projet) :
  `app:verifier-production` refuse ce secret (comparaison par empreinte, la valeur n'est écrite nulle part).
- `admin1234` / `test1234` (comptes de test) : retirés du code ; restent dans l'historique, sans danger puisque le
  mot de passe en ligne a été changé (votre information du 28 novembre). Historique **non réécrit** (décision validée).
- 3 alertes de gitleaks étaient de faux positifs (noms de route et de contrainte).

## Ce qui change pour vous (à lire avant la fusion)

1. **Outils de développement** : `compose.override.yaml` est remplacé par `compose.dev.yaml`. Vos conteneurs actuels
   (`creaself-mysql-1` sur 3307, `creaself-mailer-1`) continuent de tourner : n'utilisez pas `docker compose down`
   dans le dossier principal sans y penser.
2. **E-mails en développement** : ils passent désormais par le worker. Dans votre `.env` de développement, mettez
   `MESSENGER_TRANSPORT_DSN=sync://` (envoi immédiat, comme avant).
3. **Données de test** (fixtures) : l'administrateur est `admin@perline.test`, les clients `client01@exemple.fr`…;
   leurs mots de passe se choisissent dans `.env.local` (`FIXTURES_MDP_ADMIN`, `FIXTURES_MDP_CLIENTS`).
4. **Photos** : après la fusion, dans votre dossier de travail :
   `php bin/console app:uploads:migrer --executer` puis `php bin/console app:images:optimiser`.
5. **Tests de bout en bout** : `E2E_PORT=8011 npm run e2e` si le port 8001 est pris (votre serveur d'intégration).
6. **Phase 5 (labo)** : la fusion de `main` dans `front/phase4-labo` aura des conflits simples sur les gabarits
   dont j'ai retiré les CDN (`base`, `box`, `produits`, `paiement`, `mon_compte`, `contact`, connexion, inscription).
   Le labo charge encore Tailwind en CDN dans `templates/labo/commun.html.twig` : à traiter à la phase 5.
   Décision notée : onglets de l'espace client sur mobile en **grille 2 × 2**.

## Points ouverts (rien d'inventé)

- **Photos des boxes** : les 5 photos actuelles sont utilisées en attendant les vôtres (même traitement que les cookies).
- **Données de démonstration** : prix, ingrédients, poids et textes des 15 cookies sont plausibles mais inventés
  (`src/Demo/DonneesDemo.php`, marqués « démonstration ») ; les factures de démonstration portent la date
  d'installation (une facture n'est jamais antidatée) ; FAQ et avis laissés vides volontairement.
- **`composer audit`** : 30 avis de sécurité sur 12 paquets (chapitre suivant, décision validée).
- Image de l'application : 1,15 Go (outils de sauvegarde inclus) : optimisable plus tard.
- Le site en ligne passera de MySQL 8.0 à 8.4 (testé avec votre base de développement) et à la dernière version du
  code : la restauration joue les migrations ; un échec ne perd rien (l'ancien serveur reste allumé).
- Non vérifiable ici : vrai certificat Let's Encrypt (il faut un vrai domaine), vrai stockage S3/SFTP (simulé par un
  dossier), téléchargement des images de base sur un serveur neuf.

## Comment reprendre

- Code : `C:\Users\Dany1\_CreaSelf_portabilite` (branche `chapitre/portabilite`).
- Site de démonstration Docker encore lancé pour que vous le regardiez : `C:\Users\Dany1\_essai_perline`,
  http://localhost:8090 (Mailpit : http://localhost:8027). Pour l'arrêter et l'effacer :
  `cd C:\Users\Dany1\_essai_perline ; docker compose -f compose.yaml -f compose.dev.yaml down -v`, puis supprimer le dossier.
- Fusion (après votre « validé ») : `git checkout main ; git merge --no-ff chapitre/portabilite`, tag conseillé `v1.18-portabilite`.

## Tests de bout en bout

Suite complète : **170 tests verts sur 170** (21 min 36, `E2E_PORT=8011`, base jetable). Un premier passage avait
révélé 46 échecs dus à MON erreur (le mot de passe tiré au hasard n'était pas transmis aux données de test, et un test
visait encore l'ancien dossier des photos) : corrigé, puis suite relancée en entier.
