#!/usr/bin/env bash
# ──────────────────────────────────────────────────────────────────
# deploy.sh — Metallica Marcon: deploy one environment on a server
# (ADR-0024). One script for test, qa and prod; the environment comes from
# DEPLOY_ENV in the host's .env, and the checkout directory must be named
# metallicamarcon-<DEPLOY_ENV>. Derived from the laravel-spa-blank template.
#
# Run from the environment's checkout on the host (or from the workstation
# with scripts/deploy-test.sh, deploy-qa.sh, deploy-prod.sh):
#
#   test  bash deploy.sh [<branch>]           branch head (default: current branch)
#   qa    bash deploy.sh <vX.Y.Z>             annotated release tag on main
#         bash deploy.sh --approve <vX.Y.Z>   after UAT: the release may go to prod
#   prod  bash deploy.sh <vX.Y.Z>             only tags approved in qa
#
#   --allow-downgrade            qa/prod: deploy a tag older than the current one
#   --skip-qa-approval <reason>  prod: hotfix without qa approval (recorded)
#
# NOT for the current production on creactive-vps: that host still uses
# deploy-legacy-creactive.sh until the cutover to matteo-vps.
#
# Guarantees:
#   - never modifies tracked files (clean checkout required)
#   - qa and prod run exactly a release tag, never a branch head
#   - never drops data: no migrate:fresh, no db:wipe, no `down -v`
#   - dumps the database before running migrations
#   - keeps the previous app images as :pre-deploy for rollback
#   - records every deploy in .releases/history.log
#
# Two stages: stage 1 checks and checks out the target version, then runs
# that version's own deploy.sh (stage 2), so each release is installed by
# the script it was tested with.
# ──────────────────────────────────────────────────────────────────
set -Eeuo pipefail
umask 002   # /srv/apps is shared by the ops group (operators and CI)

cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")"
readonly APP_SERVICES=(app worker scheduler)
readonly BACKUP_DIR="backups"
readonly STATE_DIR=".releases"
readonly TAG_RE='^v[0-9]+\.[0-9]+\.[0-9]+$'
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
readonly STAMP
ACTOR="${DEPLOY_ACTOR:-${SUDO_USER:-${USER:-unknown}}}"
readonly ACTOR

# Artisan runs as the same user as Apache's request workers, so files it
# writes under storage/ (views, cache, maintenance flag) stay writable.
artisan() { docker compose exec -T -u www-data app php artisan "$@"; }
log() { printf '\n==> %s\n' "$*"; }
die() { printf '%s\n' "$@" >&2; exit 1; }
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

usage() { sed -n '/^# Run from/,/^# NOT for/p' "$0" | sed '$d; s/^# \{0,1\}//' >&2; exit 64; }

# ── Checks shared by both stages ─────────────────────────────────
preflight() {
  [[ -f .env ]] || die ".env missing"
  if grep -qx 'COMPOSE_FILE=docker-compose.yml' .env; then
    die "Legacy creactive-vps layout detected: use deploy-legacy-creactive.sh."
  fi
  deploy_env="$(sed -n 's/^DEPLOY_ENV=//p' .env | tail -n 1)"
  case "$deploy_env" in
    test|qa|prod) ;;
    *) die "DEPLOY_ENV in .env must be test, qa or prod (found: '${deploy_env}')." ;;
  esac
  # A .env copied from another environment would deploy the wrong stack.
  if [[ "$(basename "$PWD")" != "metallicamarcon-$deploy_env" && "${DEPLOY_ALLOW_ANY_DIR:-0}" != 1 ]]; then
    die "Directory $(basename "$PWD") does not match DEPLOY_ENV=$deploy_env (expected metallicamarcon-$deploy_env)." \
        "Fix .env, or set DEPLOY_ALLOW_ANY_DIR=1 for a deliberate local test."
  fi
  if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    git status --short --untracked-files=no >&2
    die "Tracked files are modified on this host; refusing to deploy (ADR-0024)."
  fi
  docker compose config --quiet
  echo "DEPLOY_ENV: $deploy_env (project metallicamarcon-$deploy_env)"
}

current_ref() { if [[ -f "$STATE_DIR/current" ]]; then cut -d' ' -f1 "$STATE_DIR/current"; fi; }

require_tag() {
  [[ "${1:-}" =~ $TAG_RE ]] || die "$deploy_env deploys release tags only (vX.Y.Z), got '${1:-<none>}'." \
    "Branches go to test: scripts/deploy-test.sh <branch>"
}

fetch_tag() {
  # Fetching a tag that already exists locally with a different target
  # fails ("would clobber existing tag"): a moved tag is never deployed.
  git fetch --quiet --prune origin
  git fetch --quiet origin "refs/tags/$1:refs/tags/$1" || die "Tag $1 not found on origin (or it was moved)."
  [[ "$(git cat-file -t "refs/tags/$1")" == tag ]] || die "$1 is a lightweight tag; releases use annotated tags (git tag -a)."
  git merge-base --is-ancestor "$1^{commit}" origin/main || die "$1 is not on main."
}

# ── Stage 1: choose and check out the version ────────────────────
select_version() {
  local target="$1" commit current
  HEAD_BEFORE="$(git rev-parse --short HEAD)"
  case "$deploy_env" in
    test)
      if [[ -z "$target" ]]; then
        target="$(git symbolic-ref --quiet --short HEAD)" || die "HEAD is detached: pass the branch to deploy (bash deploy.sh <branch>)."
      fi
      git check-ref-format --branch "$target" >/dev/null 2>&1 || die "Invalid branch name: $target"
      log "Fetch $target"
      git fetch --quiet --prune origin
      git rev-parse --verify --quiet "refs/remotes/origin/$target" >/dev/null || die "Branch $target not found on origin."
      # Test follows the branch exactly, force-pushes included. Safe: tracked
      # files were verified clean above.
      git checkout --quiet -B "$target" "origin/$target"
      ;;
    qa|prod)
      require_tag "$target"
      log "Fetch and verify release $target"
      fetch_tag "$target"
      commit="$(git rev-parse "$target^{commit}")"
      if [[ "$deploy_env" == prod ]]; then
        check_qa_approval "$target" "$commit"
      fi
      current="$(current_ref)"
      if [[ "$current" =~ $TAG_RE && "$current" != "$target" ]] \
         && [[ "$(printf '%s\n%s\n' "$current" "$target" | sort -V | head -n1)" == "$target" ]] \
         && [[ "$allow_downgrade" != true ]]; then
        die "$target is older than the deployed $current." \
            "The code goes back, the database schema does not. Re-run with --allow-downgrade if intended."
      fi
      git checkout --quiet --detach "$target"
      git for-each-ref --format='%(contents)' "refs/tags/$target" | sed 's/^/  | /'
      ;;
  esac
  echo "HEAD: $HEAD_BEFORE -> $(git rev-parse --short HEAD) ($target)"
  DEPLOY_REF="$target"
}

check_qa_approval() {
  local tag="$1" commit="$2" qa_dir file
  qa_dir="${QA_DIR:-$(dirname "$PWD")/metallicamarcon-qa}"
  file="$qa_dir/$STATE_DIR/approved/$tag"
  if [[ -n "$skip_qa_reason" ]]; then
    echo "  !! QA approval SKIPPED by $ACTOR: $skip_qa_reason"
    return
  fi
  [[ -f "$file" ]] || die "$tag is not approved in qa ($file missing)." \
    "After UAT, in qa: bash deploy.sh --approve $tag  (or scripts/deploy-qa.sh --approve $tag)" \
    "Hotfix without qa: --skip-qa-approval '<reason>'"
  grep -qx "commit=$commit" "$file" || die "$tag was approved in qa for a different commit; refusing."
  echo "  qa approval: $(grep -E '^approved_(at|by)=' "$file" | tr '\n' ' ')"
}

# ── qa only: mark the deployed release as approved for prod ──────
approve() {
  local tag="$1" commit
  [[ "$deploy_env" == qa ]] || die "--approve runs in qa only."
  require_tag "$tag"
  commit="$(git rev-parse --verify --quiet "$tag^{commit}")" || die "Unknown tag $tag."
  [[ "$(current_ref)" == "$tag" && "$(git rev-parse HEAD)" == "$commit" ]] \
    || die "qa is not running $tag (current: $(current_ref)); deploy it and test it first."
  mkdir -p "$STATE_DIR/approved"
  printf 'commit=%s\napproved_at=%s\napproved_by=%s\n' "$commit" "$STAMP" "$ACTOR" > "$STATE_DIR/approved/$tag"
  printf '%s qa approve %s %s %s\n' "$STAMP" "$tag" "${commit:0:12}" "$ACTOR" >> "$STATE_DIR/history.log"
  echo "Approved $tag (${commit:0:12}) for prod. Next: scripts/deploy-prod.sh $tag"
}

# ── Stage 2: build and roll out the checked-out version ──────────
deploy() {
  local sha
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
      die "  $svc: the running image no longer exists, so no rollback image can be kept." \
          "  Re-run with ALLOW_NO_ROLLBACK_IMAGE=1 to deploy anyway (rollback = rebuild)."
    fi
    docker tag "$old_image" "$repo:pre-deploy"
    rollback_repos+=("$repo")
    echo "  $svc: $repo:pre-deploy"
  done

  log "Frontend build config: VITE_* from .env into .env.production"
  # Vite reads VITE_* at BUILD time, but .dockerignore keeps .env out of the
  # build context. Generate .env.production (ignored by git, allowed by
  # .dockerignore) from .env, so the frontend gets them and .env stays the
  # only source (it is the file that is backed up). APP_NAME comes along
  # because VITE_APP_NAME="${APP_NAME}" refers to it (not a secret).
  (umask 077; grep -E '^(VITE_|APP_NAME=)' .env > .env.production || true)
  echo "  $(grep -c "^VITE_" .env.production) VITE_* variable(s)"

  log "Build images with fresh base layers (running containers untouched)"
  # Baked into the image and served by GET /version (monitoring): it
  # describes the code that actually runs, even after a manual rollback.
  APP_RELEASE="$DEPLOY_REF" APP_COMMIT="$(git rev-parse --short=12 HEAD)" \
    APP_BUILT_AT="$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
    docker compose build --pull "${APP_SERVICES[@]}"

  if [[ -n "$(docker compose ps -q app || true)" ]]; then
    log "Maintenance mode on"
    artisan down --retry=60
    in_maintenance=true

    log "Database dump before migrations"
    # Dumps hold user data (password hashes): readable by the ops group only.
    mkdir -p "$BACKUP_DIR" && chmod 2770 "$BACKUP_DIR"
    (
      umask 007
      docker compose exec -T db sh -c \
        'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --routines --triggers "$MARIADB_DATABASE"' \
        | gzip > "$BACKUP_DIR/db-$STAMP.sql.gz"
    )
    [[ -s "$BACKUP_DIR/db-$STAMP.sql.gz" ]] || die "empty database dump"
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

  sha="$(git rev-parse --short=12 HEAD)"
  mkdir -p "$STATE_DIR"
  printf '%s %s\n' "$DEPLOY_REF" "$sha" > "$STATE_DIR/current"
  printf '%s %s deploy %s %s %s%s\n' "$STAMP" "$deploy_env" "$DEPLOY_REF" "$sha" "$ACTOR" \
    "${skip_qa_reason:+ SKIPPED-QA-APPROVAL: $skip_qa_reason}" >> "$STATE_DIR/history.log"

  printf '\nDeploy completed: %s %s (%s)\n' "$deploy_env" "$DEPLOY_REF" "$sha"
  if [[ "$deploy_env" == qa ]]; then
    printf 'After UAT passes: bash deploy.sh --approve %s\n' "$DEPLOY_REF"
  fi
  if ((${#rollback_repos[@]} > 0)); then
    printf '\nRollback (data untouched; database dump in %s/db-%s.sql.gz):\n' "$BACKUP_DIR" "$STAMP"
    if [[ "$deploy_env" == test ]]; then
      printf '  fix or revert on the branch and push (CI redeploys), or: bash deploy.sh <branch>\n'
    else
      printf '  previous release: bash deploy.sh <previous tag> --allow-downgrade\n'
    fi
    printf '  immediate (previous images, no rebuild): git checkout --quiet --detach %s' "$HEAD_BEFORE"
    for r in "${rollback_repos[@]}"; do printf ' && docker tag %s:pre-deploy %s:latest' "$r" "$r"; done
    printf ' && docker compose up -d --no-deps --wait %s\n' "${APP_SERVICES[*]}"
  fi
}

main() {
  local mode=deploy target="" arg
  local orig_args=("$@")
  allow_downgrade=false
  skip_qa_reason=""
  while (($#)); do
    arg="$1"; shift
    case "$arg" in
      --approve) mode=approve; target="${1:-}"; shift || true ;;
      --allow-downgrade) allow_downgrade=true ;;
      --skip-qa-approval)
        skip_qa_reason="${1:-}"; shift || true
        [[ -n "$skip_qa_reason" ]] || die "--skip-qa-approval needs a reason." ;;
      -h|--help) usage ;;
      -*) echo "Unknown option: $arg" >&2; usage ;;
      *) [[ -z "$target" ]] || usage; target="$arg" ;;
    esac
  done

  log "Pre-flight checks"
  preflight
  if [[ -n "$skip_qa_reason" && "$deploy_env" != prod ]]; then die "--skip-qa-approval is for prod only."; fi

  if [[ "$mode" == approve ]]; then
    approve "$target"
    return
  fi

  if [[ "${DEPLOY_STAGE:-}" != checked-out ]]; then
    select_version "$target"
    # Hand over to the deploy.sh of the version just checked out.
    exec env DEPLOY_STAGE=checked-out DEPLOY_REF="$DEPLOY_REF" DEPLOY_HEAD_BEFORE="$HEAD_BEFORE" \
      DEPLOY_ACTOR="$ACTOR" bash ./deploy.sh "${orig_args[@]}"
  fi
  DEPLOY_REF="${DEPLOY_REF:?}"
  HEAD_BEFORE="${DEPLOY_HEAD_BEFORE:?}"
  deploy
}

# Everything above is parsed before anything runs: the checkout in stage 1
# may replace this file on disk while it executes.
main "$@"; exit $?
