# Perline Cookies 🍪

Une boutique en ligne de cookies artisanaux, que j'ai construite seul, du serveur jusqu'aux pages.

**Le site : <https://perlinecookies.com>**

![Page d'accueil sur ordinateur : bandeau « Cookies d'exception », tuiles du cookie vedette, des boxes, de la fabrication et des allergènes](docs/captures/bureau-accueil.webp)
<sub>L'accueil sur ordinateur.</sub>

> C'est un projet de portfolio. Le site tourne en mode démonstration : aucune commande réelle n'est traitée,
> et les paiements passent par Stripe en mode test.

## Pourquoi ce projet

Je voulais apprendre en construisant une vraie boutique, pas un exercice de tutoriel. J'ai choisi des cookies parce
que le sujet est simple, alors qu'une boutique demande beaucoup : stock, paiement, factures, livraison, pages légales.
Le code peut servir à un autre petit commerce : le nom, les couleurs et les fonctions facultatives se changent par
des réglages. C'est aussi le projet que je montre pour trouver mon premier poste de développeur.

## Ce qu'on peut y faire

- Parcourir le catalogue, avec les 14 allergènes réglementaires indiqués pour chaque cookie.
- Choisir une box toute prête, ou composer la sienne avec 6, 12 ou 24 cookies.
- Gérer son panier dans une fenêtre ou sur une page complète.
- Payer avec Stripe, et se connecter ou créer un compte sans quitter le paiement.
- Choisir la livraison ou le retrait.
- Suivre ses commandes et retrouver ses factures dans son compte.

<p>
  <img src="docs/captures/bureau-composeur.webp" alt="Fenêtre « Composez votre box » : choix de 6, 12 ou 24 cookies, liste des saveurs avec boutons plus et moins, aperçu de la box et prix" width="49%">
  <img src="docs/captures/bureau-paiement.webp" alt="Page « Finaliser ma commande » : étapes du paiement, encadré des comptes de démonstration et résumé de la commande" width="49%">
</p>
<sub>Le composeur de box, puis la première étape du paiement.</sub>

<p>
  <img src="docs/captures/mobile-accueil.webp" alt="Accueil sur téléphone : bandeau, tuiles en deux colonnes et barre de navigation en bas de l'écran" width="32%">
  &nbsp;
  <img src="docs/captures/mobile-composeur.webp" alt="Composeur de box sur téléphone : volet qui monte du bas, saveurs choisies et compteur « 5 sur 6 cookies »" width="32%">
</p>
<sub>Les mêmes pages sur téléphone.</sub>

[Toutes les captures](docs/captures/README.md)

## Côté administration

L'administration est faite avec EasyAdmin : commandes et statuts, stock, catalogue, page d'accueil, FAQ, exports CSV
et journal des actions, avec une version pour téléphone. Une page « Mise en service » liste ce qui manque avant de
vendre pour de vrai, puis fait passer la boutique du mode démonstration au mode réel.

![Tableau de bord de l'administration : alerte de stock faible, commandes du jour, chiffre d'affaires et ventes sur une période](docs/captures/admin-tableau-de-bord.webp)
<sub>Le tableau de bord, avec des données de démonstration.</sub>

## Tester la démo

Deux comptes d'essai sont affichés sur la page de connexion du site, avec un bouton « Remplir » :

| Rôle | E-mail | Mot de passe |
|---|---|---|
| Client | `demo-client@exemple.fr` | `Demo-Client-2026` |
| Administrateur démo | `demo-admin@exemple.fr` | `Demo-Admin-2026` |

Pour payer, la carte de test Stripe `4242 4242 4242 4242` suffit (date future, n'importe quel code).
Les actions qui changeraient le site pour les visiteurs suivants sont désactivées (paramètres, utilisateurs,
suppressions, mots de passe), et les données d'essai sont remises à neuf chaque nuit.

## Comment c'est fait

| Domaine | Outils |
|---|---|
| Serveur | PHP 8.4, Symfony 6.4 LTS, Doctrine |
| Base de données | MySQL 8.4 |
| Pages | Twig, CSS et JavaScript écrits à la main, sans framework |
| Administration | EasyAdmin 4 |
| Paiement | Stripe Checkout et webhooks, en mode test |
| Hébergement | Docker Compose, Caddy (HTTPS automatique) |
| Tests | PHPUnit, PHPStan, Playwright |
| Intégration continue | GitHub Actions |

Ce dont je suis le plus fier, c'est la sécurité : jetons CSRF, limites de tentatives sur la connexion, le contact et
le paiement, en-têtes de sécurité stricts. Il y a plus de 700 tests PHPUnit et plus de 200 parcours Playwright,
lancés sur Chrome et WebKit, sur ordinateur et sur téléphone. Chaque nuit, une sauvegarde est chiffrée avec age, et elle peut être copiée
hors du serveur.

## Lancer le projet en local

Il faut Docker. Mettez vos clés de **test** Stripe dans `.env`, et remplissez `DEMO_CLIENT_MDP` et
`DEMO_ADMIN_MDP` si vous voulez les comptes de démonstration (chaque valeur est expliquée dans le fichier).

```bash
cp .env.example .env
docker compose up -d --build --wait
docker compose exec app php bin/console doctrine:migrations:migrate -n
docker compose exec app php bin/console app:demo:installer
```

Puis ouvrez <https://localhost> (le navigateur demande d'accepter le certificat local de Caddy la première fois).
Les tests : `php bin/phpunit`, et `cd tests/e2e && npm ci && npm run e2e` pour les parcours dans un vrai navigateur
(voir [tests/e2e/README.md](tests/e2e/README.md)).

## Licence

© 2026 Dany Dauberton. Tous droits réservés. Ce code est publié pour être consulté, pas réutilisé : aucune
copie, modification ni exploitation sans accord écrit de l'auteur (voir [`LICENSE`](LICENSE)).

---

Dany Dauberton, développeur web junior à Montpellier · <https://dany-dev.fr>
