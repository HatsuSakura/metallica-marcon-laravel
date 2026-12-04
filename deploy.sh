#!/usr/bin/env bash
# ──────────────────────────────────────────────────────────────────
# deploy.sh — Metallica Marcon: deploy the checked-out branch on a server
# (ADR-0024). One script for test, qa and prod; the environment comes from
# DEPLOY_ENV in the host's .env. Derived from the laravel-spa-blank template.
# Run from the project checkout on the host:  bash deploy.sh
#
# NOT for the current production on creactive-vps: that host still uses
# deploy-legacy-creactive.sh until the cutover to matteo-vps.
#
# Guarantees:
#   - never modifies tracked files (clean checkout required, ff-only pull)
#   - never drops data: no migrate:fresh, no db:wipe, no `down -v`
#   - dumps the database before running migrations
#   - keeps the previous app images as :pre-deploy for rollback
# ──────────────────────────────────────────────────────────────────
set -Eeuo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"
readonly APP_SERVICES=(app worker scheduler)
readonly BACKUP_DIR="backups"
# Artisan runs as the same user as Apache's request workers, so files it
# writes under storage/ (views, cache, maintenance flag) stay writable.
artisan() { docker compose exec -T -u www-data app php artisan "$@"; }
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
readonly STAMP

log() { printf '\n==> %s\n' "$*"; }
in_maintenance=false
on_error() {
  printf '\n!! deploy FAILED at line %s.\n' "$1" >&2
  if $in_maintenance; then
    printf '!! The app is still in maintenance mode. After fixing or rolling back:\n' >&2
    printf '!!   docker compose exec -u www-data app php artisan up\n' >&2
  fi
  printf '!! Rollback images: docker image ls | grep pre-deploy\n' >&2
}
trap 'on_error $LINENO' ERR

log "Pre-flight checks"
[[ -f .env ]] || { echo ".env missing" >&2; exit 1; }
if grep -qx 'COMPOSE_FILE=docker-compose.yml' .env; then
  echo "Legacy creactive-vps layout detected: use deploy-legacy-creactive.sh." >&2
  exit 1
fi
deploy_env="$(sed -n 's/^DEPLOY_ENV=//p' .env | tail -n 1)"
case "$deploy_env" in
  test|qa|prod) echo "DEPLOY_ENV: $deploy_env (project metallicamarcon-$deploy_env)" ;;
  *) echo "DEPLOY_ENV in .env must be test, qa or prod (found: '${deploy_env}')." >&2; exit 1 ;;
esac
if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
  echo "Tracked files are modified on this host; refusing to deploy (ADR-0024)." >&2
  git status --short --untracked-files=no >&2
  exit 1
fi
if ! branch="$(git symbolic-ref --quiet --short HEAD)"; then
  echo "HEAD is detached (after a rollback?); refusing to deploy." >&2
  echo "Once the fix is on the upstream branch: git switch main && bash deploy.sh" >&2
  exit 1
fi
docker compose config --quiet
HEAD_BEFORE="$(git rev-parse --short HEAD)"
readonly HEAD_BEFORE
echo "HEAD before: $HEAD_BEFORE ($branch)"

log "Pull (fast-forward only)"
git pull --ff-only
echo "HEAD after:  $(git rev-parse --short HEAD)"

# Tag BEFORE building: with the containerd image store (Docker 29 default) a
# rebuild under the same tag deletes the previous image even while a
# container still runs from it, so it could no longer be tagged afterwards.
log "Keep current images as :pre-deploy (rollback point)"
rollback_repos=()
for svc in "${APP_SERVICES[@]}"; do
  cid="$(docker compose ps -q "$svc" || true)"
  [[ -n "$cid" ]] || { echo "  $svc: not running (first deploy?)"; continue; }
  old_image="$(docker inspect -f '{{.Image}}' "$cid")"
  repo="$(docker inspect -f '{{.Config.Image}}' "$cid")"; repo="${repo%:*}"
  if ! docker image inspect "$old_image" >/dev/null 2>&1; then
    if [[ "${ALLOW_NO_ROLLBACK_IMAGE:-0}" == 1 ]]; then
      echo "  $svc: running image no longer exists; continuing WITHOUT rollback image"
      continue
    fi
    echo "  $svc: the running image no longer exists, so no rollback image can be kept." >&2
    echo "  Re-run with ALLOW_NO_ROLLBACK_IMAGE=1 to deploy anyway (rollback = rebuild)." >&2
    exit 1
  fi
  docker tag "$old_image" "$repo:pre-deploy"
  rollback_repos+=("$repo")
  echo "  $svc: $repo:pre-deploy"
done

log "Frontend build config: VITE_* from .env into .env.production"
# Vite reads VITE_* at BUILD time, but .dockerignore keeps .env out of the
# build context. Generate .env.production (ignored by git, allowed by
# .dockerignore) from .env, so the frontend gets them and .env stays the
# only source (it is the file that is backed up).
(umask 077; grep '^VITE_' .env > .env.production || true)
echo "  $(wc -l < .env.production) VITE_* variable(s)"

log "Build images with fresh base layers (running containers untouched)"
docker compose build --pull "${APP_SERVICES[@]}"

if [[ -n "$(docker compose ps -q app || true)" ]]; then
  log "Maintenance mode on"
  artisan down --retry=60
  in_maintenance=true

  log "Database dump before migrations"
  # Dumps hold user data (password hashes): owner-only directory and files.
  mkdir -p "$BACKUP_DIR" && chmod 700 "$BACKUP_DIR"
  (
    umask 077
    docker compose exec -T db sh -c \
      'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --routines --triggers "$MARIADB_DATABASE"' \
      | gzip > "$BACKUP_DIR/db-$STAMP.sql.gz"
  )
  [[ -s "$BACKUP_DIR/db-$STAMP.sql.gz" ]] || { echo "empty database dump" >&2; exit 1; }
  echo "  $BACKUP_DIR/db-$STAMP.sql.gz ($(du -h "$BACKUP_DIR/db-$STAMP.sql.gz" | cut -f1))"
fi

log "Ensure storage/ (host bind mount) has Laravel's directories and belongs to www-data"
# Git does not track storage/framework/*, and the bind mount hides the
# directories created in the image: a fresh checkout (new host, restore)
# would fail with "Please provide a valid cache path".
docker compose run --rm --no-deps -u root --entrypoint sh app -c \
  'mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public && chown -R www-data:www-data storage'

log "Start stack (unchanged services are not recreated)"
# No --wait here: in maintenance mode /up answers 503, so the app
# healthcheck only turns healthy after `artisan up` below.
docker compose up -d

log "Migrations (additive, --force; never fresh)"
artisan migrate --force

log "Caches, storage link, worker reload"
artisan storage:link || true
artisan optimize
artisan queue:restart

if $in_maintenance; then
  log "Maintenance mode off"
  artisan up
  in_maintenance=false
fi

log "Health check (waits for every healthcheck to pass)"
docker compose up -d --wait --wait-timeout 180
docker compose exec -T app curl -fsS -o /dev/null http://127.0.0.1/up
docker compose ps

printf '\nDeploy completed: %s\n' "$(git rev-parse --short HEAD)"
if ((${#rollback_repos[@]} > 0)); then
  printf 'Rollback (code + images; data untouched, dump in %s/db-%s.sql.gz):\n' "$BACKUP_DIR" "$STAMP"
  printf '  git checkout --detach %s\n' "$HEAD_BEFORE"
  for r in "${rollback_repos[@]}"; do printf '  docker tag %s:pre-deploy %s:latest\n' "$r" "$r"; done
  printf '  docker compose up -d --no-deps --wait %s\n' "${APP_SERVICES[*]}"
  printf 'Back to normal deploys once the fix is upstream: git switch %s && bash deploy.sh\n' "$branch"
fi
