# Séance de vérification : branche `integration/lots`

Une seule séance pour tout tester. Site : http://127.0.0.1:8001 (base locale à jour, toutes les migrations). Labo : http://127.0.0.1:8000/labo (dossier principal, branche `front/phase4-labo`). E-mails de test : Mailpit sur http://127.0.0.1:8025.

À savoir avant de commencer : le site public n'affiche pas encore les nouveautés « visuelles » (galerie, badge nouveauté, tuiles, disposition de l'accueil). Elles seront branchées en phase 5. Pour ces points, on contrôle l'administration, la base et les règles de vente, pas le dessin.

Connectez-vous en administrateur (menu de gauche) pour les parties 2 à 8. Cochez ou notez ce qui ne va pas.

## 1. Inscription pendant le paiement (lot 3)
Le formulaire du paiement n'est pas encore redessiné : on teste la route avec la console du navigateur (F12 > Console), **déconnecté** du site, avec un article dans le panier.

1. Ouvrez http://127.0.0.1:8001/paiement/creer-compte/jeton : notez la valeur de `token`.
2. Dans la console, collez (en remplaçant TOKEN et l'adresse e-mail) :
   `fetch('/paiement/creer-compte',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({_token:'TOKEN',nom:'Test',prenom:'Camille',email:'camille.essai@exemple.fr',telephone:'',mot_de_passe:'Perline-Test-2026'})}).then(r=>r.json()).then(console.log)`
   Attendu : `success: true`, message « Un e-mail de confirmation a été envoyé à … », et vous êtes connecté pour payer.
3. Dans Mailpit : l'e-mail de confirmation est arrivé (nouvel habillage centré).
4. Déconnectez-vous, puis essayez de vous reconnecter avec ce compte **avant** d'avoir cliqué le lien : refusé. Après avoir cliqué le lien de Mailpit : accepté.
5. **Déconnectez-vous d'abord** (sinon la réponse est « Vous êtes déjà connecté ») et reprenez un jeton neuf (étape 1). Refaites l'étape 2 avec la même adresse : « Un compte existe déjà ». Continuez : à partir de la 4e tentative au total avec cette adresse dans l'heure, message « Trop de tentatives » (limite : 3 par heure et par e-mail, 10 par heure et par adresse IP).
6. Inscription normale (page d'inscription) : un seul champ mot de passe, téléphone facultatif.

## 2. Fiche produit dans l'administration (lot 4), mise à la une (lot 14) et prix des box (lot 1)
7. Cookies > modifier un cookie : bloc « Fiche détaillée » (ingrédients, poids, conservation, conseils). Enregistrez avec un poids de 0 puis 6000 : refusé. Laissez tout vide : accepté (rien n'est inventé).
8. Box : pour la box personnalisable, le prix de base n'apparaît plus dans l'admin. Sur le site, la page des cookies et la page des box affichent « dès X € » (prix le plus bas réel).
9. Fiche d'un cookie, champ « Mettre à la une » (décoché par défaut) et « Ordre à la une » : cochez-le pour 2 ou 3 cookies avec des ordres 1, 2, 3 ; un ordre de 1500 est refusé (« compris entre 0 et 999 »). Le journal des actions garde la trace du changement.
10. Décochez-les à la fin pour revenir à l'état de départ. (Le carrousel « À la une » de la page des cookies sera branché sur ce réglage en phase 5 : aujourd'hui seul le labo, port 8000, le montre, avec des vedettes simulées.)

## 3. Nouveautés et dates (lot 5)
11. Sur un cookie, mettez « Disponible jusqu'au » = hier : le cookie disparaît de la page des cookies et ne peut plus être ajouté au panier (même avec du stock).
12. « Disponible du » = demain : même effet jusqu'à demain. Une date de fin avant la date de début est refusée.
13. « Nouveauté jusqu'au » = dans 7 jours et « Édition limitée » coché : enregistré (badges visibles en phase 5). Remettez les dates à vide à la fin.

## 4. FAQ (lot 8)
14. Menu FAQ > nouvelle question, **publiée** : ajoutez une réponse avec `**gras**` et `[notre page contact](/contact)` et un lien `[Perline](https://exemple.fr)`.
15. http://127.0.0.1:8001/faq : le gras et les deux liens fonctionnent. Les questions non publiées n'apparaissent pas.
16. Saisissez `<script>alert(1)</script>` et `[piège](javascript:alert(1))` dans une réponse : affichés tels quels, rien ne s'exécute, aucun lien créé.

## 5. Photos multiples (lot 7)
17. Menu « Photos des cookies » > ajouter 3 photos à un cookie, dont une « principale », avec texte alternatif. Une image trop lourde ou d'un mauvais format est refusée proprement. Changez l'ordre.

## 6. Tuiles et réglages de l'accueil (lots 9 et 10)
18. Menu « Accueil : tuiles » > personnaliser « Nos coffrets » (titre, point central 30/70, photo). Une deuxième tuile pour le même rôle est refusée. Point central 150 refusé. Vidéo de plus de 1 Mo refusée.
19. Paramètres de la boutique : groupe « Page d'accueil » : « Disposition de la mosaïque du haut de page » (A ou B) et « Photos dans les tuiles ». Enregistrez, rechargez : le choix est gardé. Remettre les valeurs par défaut supprime la ligne.
20. Le journal des actions garde la trace des modifications des paramètres.

## 7. E-mails (lot 11), avec envoi vers Mailpit
Avant les points 21 et 24, lancez dans un terminal PowerShell, et laissez-le ouvert (il transmet les événements Stripe de test au port 8001) :

```powershell
& C:\Users\Dany1\_CreaSelf\stripe.exe listen --api-key ((Select-String -Path C:\Users\Dany1\_CreaSelf_integration\.env -Pattern '^STRIPE_SECRET_KEY="?([^"\r\n]+)').Matches[0].Groups[1].Value) --forward-to http://127.0.0.1:8001/webhook/stripe --events checkout.session.completed,checkout.session.expired,charge.refunded
```

Chaque événement doit afficher `[200]`. Carte de test : 4242 4242 4242 4242, date future, 3 chiffres quelconques.

21. Passez une commande de test (paiement Stripe en mode test) : l'e-mail de confirmation arrive dans Mailpit avec le nouvel habillage (centré, bouton).
22. Dans l'admin, passez la commande à « expédiée » avec un suivi : e-mail d'expédition habillé.
23. Mot de passe oublié : e-mail de réinitialisation habillé, lien fonctionnel.
24. Remboursez une commande de test : l'e-mail de remboursement (texte, avoir en pièce jointe) est habillé. Rendu dans Gmail, Outlook et Apple Mail : à tester avec un vrai envoi, hors de cette séance.

## 8. Administration mobile (lot 12)
25. Menu « Administration mobile » (ou http://127.0.0.1:8001/admin/mobile), puis à la largeur d'un téléphone (F12 > icône téléphone, 390 px).
26. Recherchez une commande par numéro ou nom, passez-la à l'étape suivante : seules les étapes permises sont proposées. « Annulée », « remboursée », « retournée » n'y figurent pas.
27. Ajustez le stock d'un cookie : pris en compte et visible dans le journal.

## 9. Contrôles généraux
28. Pied de page : le lien « Nos Box » mène à la page des box. Logos des e-mails nets.
29. Paiement, panier, compte client : rien de cassé par rapport à avant (un parcours rapide d'achat).
30. Aucune erreur 500 sur les pages parcourues.

Si tout est bon, écrivez « validé » (ou la liste des points à reprendre, par numéro).
