#!/usr/bin/env bash
# Shared by scripts/deploy-{test,qa,prod}.sh: run deploy.sh in one
# environment's checkout on the server, over SSH. The build, migrations and
# restart all happen on the server; nothing is built on the workstation.
#
#   DEPLOY_HOST  SSH alias of the server (default: matteo-vps)
#   APPS_DIR     parent of the checkouts on the server (default: /srv/apps)
set -Eeuo pipefail

env_name="${1:?environment}"; shift
host="${DEPLOY_HOST:-matteo-vps}"
dir="${APPS_DIR:-/srv/apps}/metallicamarcon-$env_name"

case "$env_name" in
  test) ;;
  qa|prod)
    if (($# == 0)); then
      echo "Usage: scripts/deploy-$env_name.sh <vX.Y.Z>$([[ $env_name == qa ]] && echo '  |  --approve <vX.Y.Z>')" >&2
      exit 64
    fi ;;
  *) echo "Unknown environment: $env_name" >&2; exit 64 ;;
esac

if [[ "$env_name" == prod ]]; then
  version=""
  for a in "$@"; do [[ "$a" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] && version="$a"; done
  [[ -n "$version" ]] || { echo "Usage: scripts/deploy-prod.sh <vX.Y.Z> [--allow-downgrade] [--skip-qa-approval '<reason>']" >&2; exit 64; }
  [[ -t 0 ]] || { echo "Production deploys are interactive only." >&2; exit 1; }
  printf 'PRODUCTION deploy of %s on %s.\nType the version again to confirm: ' "$version" "$host"
  read -r confirm
  [[ "$confirm" == "$version" ]] || { echo "Not confirmed; nothing done." >&2; exit 1; }
fi

remote_cmd="cd $(printf '%q' "$dir") && bash deploy.sh"
(($# == 0)) || remote_cmd+="$(printf ' %q' "$@")"
tty_flag=(-T); [[ -t 0 ]] && tty_flag=(-t)
exec ssh "${tty_flag[@]}" "$host" "$remote_cmd"
