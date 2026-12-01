# Colonnes inutilisées : `box.stock` et `produit.disponible`

**État : SUPPRIMÉES** (décision de Dany, fusion du 17 nov. 2026, migration `migrations/Version20261117230000.php`,
jouée sur la base locale le 17 nov. 2026).

## Ce qu'elles contenaient

- `box.stock` (entier, 0 par défaut) : un stock saisi à la main pour chaque box. Il ne servait plus : le stock d'une
  box est **calculé** d'après le stock des cookies de sa recette (`Box::getStockDisponible()`).
- `produit.disponible` (vrai/faux, vrai par défaut) : une case « disponible » écrite automatiquement quand le stock
  tombait à 0. Remplacée au chapitre 1.6 par une disponibilité **calculée** (`actif ET stock > 0`, voir
  `Produit::isDisponible()`).

## En production

La migration fait partie de la liste normale : elle sera jouée par `doctrine:migrations:migrate` si la base de
production ne l'a pas encore. Comme pour toute migration : **sauvegarde de la base avant** (voir `docs/MISE-EN-LIGNE.md`).

## Retour arrière

`php bin/console doctrine:migrations:execute --down 'DoctrineMigrations\Version20261117230000'` recrée les deux
colonnes avec leur valeur par défaut. Les valeurs d'origine ne reviennent qu'en restaurant la sauvegarde.
