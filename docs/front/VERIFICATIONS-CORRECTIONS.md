# Revérification des 7 corrections (branche `integration/lots`, http://127.0.0.1:8001)

Connexion administrateur pour les points 2 à 7. Notez « OK » ou le problème.

1. **Lien de réinitialisation** : sur http://127.0.0.1:8001/reset-password, demandez le lien : il s'affiche (normal : poste de développement, `APP_ENV=dev`, adresse locale). Refaites la demande **avec un autre compte** (une demande par compte à la fois) sur http://localtest.me:8001/reset-password (même serveur, adresse non locale) : **aucun lien à l'écran**, l'e-mail arrive dans Mailpit (http://127.0.0.1:8025). En production il n'apparaît jamais.
2. **Retrait sur place** : commande 107 (`PER-20261126-RY5XJ4`), aujourd'hui « Expédiée » par erreur : dans sa fiche, passez-la à « Prête à retirer », puis « Retirée ». Sur une autre commande en retrait « En préparation » (admin classique puis http://127.0.0.1:8001/admin/mobile) : seuls « Prête à retirer » puis « Retirée » sont proposés, ni « Expédiée » ni « Livrée » ; aucun e-mail d'expédition dans Mailpit ; le compte du client dit « Retirée le … ».
3. **Transporteur** : fiche d'une commande en livraison : liste déroulante, « Colissimo » déjà choisi, aucune saisie libre (pas de champ en retrait). Paramètres de la boutique > Livraison > « Transporteurs proposés » : ajoutez un nom, il apparaît dans la liste. L'ancienne saisie fautive d'une commande reste visible « (ancienne saisie) » : choisissez le bon nom.
4. **FAQ** : http://127.0.0.1:8001/faq, dépliez une réponse contenant un lien : souligné et framboise.
5. **Dates du journal** : Journal des actions : les anciennes lignes affichent « 3 déc. 2026 » (plus de « Europe/Paris »).
6. **Journal complet** : créez puis modifiez et supprimez une question de FAQ, une tuile de l'accueil et une photo de cookie : chaque action apparaît (« creation », « modification », « suppression »).
7. **Admin mobile à 393 px** (F12 > téléphone) : recherche et bouton sur la première ligne, filtre des statuts sur la deuxième, textes entiers.

Après ces points, écrivez « validé » : fusion dans `main` avec un tag de sauvegarde avant et un tag après, sans push.
