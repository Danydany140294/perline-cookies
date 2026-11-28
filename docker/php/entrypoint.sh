#!/bin/sh
# Démarrage d'un conteneur de l'application (app, worker, taches), sous l'utilisateur www-data.
set -e
cd /app

# Sous-dossiers attendus dans les volumes (un volume restauré peut ne pas les avoir)
mkdir -p var/cache var/log var/factures var/sauvegardes var/verrous          public/uploads/produits public/uploads/boxs public/uploads/accueil public/uploads/avatars

# Cache de Symfony préparé avec la configuration de ce serveur
php bin/console cache:warmup --no-interaction >/dev/null

exec "$@"
