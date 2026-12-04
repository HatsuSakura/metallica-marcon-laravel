#!/bin/bash
# =============================================================
# deploy-legacy-creactive.sh — Metallica Marcon
# LEGACY production deploy, ONLY for the current production on
# creactive-vps (/var/www/metallicamarcon). It keeps the old layout
# (docker-compose.prod.yml copied to the ignored docker-compose.yml,
# project "metallicamarcon", fixed container names) so the running
# production and its volumes are untouched.
#
# Every other host uses deploy.sh + compose.yaml (ADR-0024).
# Delete this script and docker-compose.prod.yml at the cutover to
# matteo-vps.
#
# One-time prerequisite on creactive-vps (compose.yaml now exists in
# the checkout and would otherwise win over docker-compose.yml):
#   echo 'COMPOSE_FILE=docker-compose.yml' >> .env
#
# First run after this file appears: pull by hand, then run it, so bash
# never executes a script that git is replacing:
#   git pull --ff-only && bash deploy-legacy-creactive.sh
#
# Uso: bash deploy-legacy-creactive.sh
# =============================================================

set -e  # interrompe lo script al primo errore

CONTAINER=metallicamarcon

if ! grep -qx 'COMPOSE_FILE=docker-compose.yml' .env; then
  echo "COMPOSE_FILE=docker-compose.yml missing from .env: see the header." >&2
  exit 1
fi

echo "==> [1/7] Pull codice aggiornato"
git config core.fileMode false
git checkout -- docker-compose.yml 2>/dev/null || true
git pull
cp docker-compose.prod.yml docker-compose.yml

echo "==> [1b] VITE_* da .env a .env.production (build del frontend)"
# Vite reads VITE_* at BUILD time, but .dockerignore keeps .env out of the
# build context. Generate .env.production (ignored by git, allowed by
# .dockerignore) from .env, so the frontend gets them and .env stays the
# only source (it is the file that is backed up).
(umask 077; grep -E '^(VITE_|APP_NAME=)' .env > .env.production || true)

echo "==> [2/7] Build immagini (app + worker + scheduler)"
docker compose build --pull metallicamarcon metallicamarcon-worker metallicamarcon-scheduler

echo "==> [3/7] Riavvio container app (DB e Valkey restano attivi)"
docker compose up -d --no-deps metallicamarcon metallicamarcon-worker metallicamarcon-scheduler

echo "==> [4/8] Migration"
docker exec $CONTAINER php artisan migrate --force

echo "==> [5/8] Storage symlink (idempotente)"
docker exec $CONTAINER php artisan storage:link

echo "==> [6/8] Segnala ai worker di ricaricare il codice"
docker exec $CONTAINER php artisan queue:restart

echo "==> [7/8] Rigenera cache"
docker exec $CONTAINER php artisan config:cache
docker exec $CONTAINER php artisan route:cache
docker exec $CONTAINER php artisan view:cache

echo "==> [8/8] Permessi storage"
docker exec $CONTAINER chown -R www-data:www-data storage bootstrap/cache

echo ""
echo "Deploy completato."
