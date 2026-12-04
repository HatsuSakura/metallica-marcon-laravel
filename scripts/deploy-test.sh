#!/usr/bin/env bash
# Deploy Metallica Marcon test on the server (runs deploy.sh there over SSH).
#   scripts/deploy-test.sh [<branch>]        (default: the branch test is on)
# See deploy.sh for the rules; DEPLOY_HOST overrides the SSH alias.
exec "$(dirname "$0")/lib/deploy-remote.sh" test "$@"
