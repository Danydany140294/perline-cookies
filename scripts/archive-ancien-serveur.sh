#!/usr/bin/env bash
# ─────────────────────────────────────────────────────────────────────────────────────────────
#  PREMIÈRE archive, sur l'ANCIEN serveur (version d'avant ce chapitre, sans app:sauvegarde:creer).
#  Ne modifie RIEN : lit la base (mysqldump) et copie les fichiers. Produit une archive que bin/restaurer accepte.
#
#  Sur l'ancien serveur, dans le dossier du site (ex. /root/Creaself) :
#    CONTENEUR_BASE=creaself-mysql-1 BASE=creaself UTILISATEUR=user bash scripts/archive-ancien-serveur.sh
#  (le mot de passe MySQL est demandé, il n'apparaît nulle part)
#  Trouver le nom du conteneur de la base : docker ps --format '{{.Names}}  {{.Image}}'
# ─────────────────────────────────────────────────────────────────────────────────────────────
set -euo pipefail
export MSYS_NO_PATHCONV=1
: "${CONTENEUR_BASE:?indiquez CONTENEUR_BASE (nom du conteneur MySQL)}"
: "${BASE:?indiquez BASE (nom de la base)}"
: "${UTILISATEUR:?indiquez UTILISATEUR (utilisateur MySQL)}"
SITE="${SITE:-.}"                 # dossier du site (là où se trouve public/)
FACTURES="${FACTURES:-$SITE/var/factures}"
if [ -z "${MOT_DE_PASSE:-}" ]; then read -rsp "Mot de passe MySQL de $UTILISATEUR : " MOT_DE_PASSE; echo; fi

TRAVAIL=$(mktemp -d)
trap 'rm -rf "$TRAVAIL"' EXIT
NOM="perline-ancien-$(date +%Y-%m-%d-%H%M).tar.gz"

echo "▶ Export de la base (lecture seule, sans bloquer le site)"
docker exec -e MYSQL_PWD="$MOT_DE_PASSE" "$CONTENEUR_BASE" \
  mysqldump --single-transaction --no-tablespaces --skip-lock-tables --default-character-set=utf8mb4 -u "$UTILISATEUR" "$BASE" > "$TRAVAIL/base.sql"
tail -n 1 "$TRAVAIL/base.sql" | grep -q "Dump completed" || { echo "✖ Export de la base incomplet"; exit 1; }

echo "▶ Photos et fichiers envoyés (ancien emplacement public/asset/images → uploads/)"
mkdir -p "$TRAVAIL/uploads/produits" "$TRAVAIL/uploads/boxs" "$TRAVAIL/uploads/accueil" "$TRAVAIL/uploads/avatars" "$TRAVAIL/factures"
I="$SITE/public/asset/images"
[ -d "$I/produits" ] && cp -a "$I/produits/." "$TRAVAIL/uploads/produits/"
[ -d "$I/boxs" ] && cp -a "$I/boxs/." "$TRAVAIL/uploads/boxs/"
[ -d "$I/accueil" ] && find "$I/accueil" -maxdepth 1 -type f -regextype posix-extended -regex '.*/[0-9a-f]{40}[^/]*' -exec cp -a {} "$TRAVAIL/uploads/accueil/" \;
[ -d "$I/home" ] && find "$I/home" -maxdepth 1 -type f -name 'avatar_*' -exec cp -a {} "$TRAVAIL/uploads/avatars/" \;
[ -d "$SITE/public/uploads" ] && cp -a "$SITE/public/uploads/." "$TRAVAIL/uploads/"   # au cas où une partie y serait déjà
[ -d "$FACTURES" ] && cp -a "$FACTURES/." "$TRAVAIL/factures/"

echo "▶ Archive"
tar -czf "$NOM" -C "$TRAVAIL" base.sql uploads factures
echo "✔ $NOM ($(du -h "$NOM" | cut -f1)) : $(find "$TRAVAIL/uploads" -type f | wc -l) fichier(s) envoyé(s), $(find "$TRAVAIL/factures" -type f | wc -l) facture(s)."
echo "  Copiez-la sur votre ordinateur puis sur le nouveau serveur (dossier restauration/) :"
echo "  scp root@ANCIEN-SERVEUR:$(pwd)/$NOM ."
