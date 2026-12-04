#!/usr/bin/env bash
# Deploy Metallica Marcon prod on the server (runs deploy.sh there over SSH).
#   scripts/deploy-prod.sh <vX.Y.Z>        (asks to retype the version)
# See deploy.sh for the rules; DEPLOY_HOST overrides the SSH alias.
exec "$(dirname "$0")/lib/deploy-remote.sh" prod "$@"
