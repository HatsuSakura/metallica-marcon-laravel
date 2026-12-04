#!/usr/bin/env bash
# Deploy Metallica Marcon qa on the server (runs deploy.sh there over SSH).
#   scripts/deploy-qa.sh <vX.Y.Z>  |  scripts/deploy-qa.sh --approve <vX.Y.Z>
# See deploy.sh for the rules; DEPLOY_HOST overrides the SSH alias.
exec "$(dirname "$0")/lib/deploy-remote.sh" qa "$@"
