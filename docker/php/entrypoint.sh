#!/bin/sh
# Démarrage d'un conteneur de l'application (app, worker, taches).
set -e
cd /app

# Dossiers persistants (volumes) : créés et confiés à l'utilisateur www-data
mkdir -p var/cache var/log var/factures var/sauvegardes var/verrous \
         public/uploads/produits public/uploads/boxs public/uploads/accueil public/uploads/avatars
chown www-data:www-data var var/cache var/log var/factures var/sauvegardes var/verrous \
      public/uploads public/uploads/produits public/uploads/boxs public/uploads/accueil public/uploads/avatars

# Cache de Symfony préparé avec la configuration de ce serveur
setpriv --reuid=www-data --regid=www-data --init-groups php bin/console cache:warmup --no-interaction >/dev/null

if [ "$1" = "php-fpm" ]; then
    exec "$@"          # PHP-FPM démarre en root puis passe lui-même ses processus en www-data
fi
exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
