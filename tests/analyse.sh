#!/usr/bin/env bash
# Two programs read the code for mistakes, without running it: PHPStan, and PHP_CodeSniffer with WordPress's own security rules.
#
#   bash tests/analyse.sh         less than a minute, needs only Docker, like run.sh
#
# Their versions stand in composer.lock. Who has PHP and Composer can also run:  composer install && composer analyse
set -eu
IMAGE=composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e
export MSYS_NO_PATHCONV=1
here=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && { pwd -W 2>/dev/null || pwd; })
docker run --rm --tmpfs /app:exec -w /app -v "$here:/r:ro" --entrypoint sh "$IMAGE" -ec '
  cp -r /r/composer.json /r/composer.lock /r/phpstan.neon.dist /r/phpcs.xml.dist /r/vigilwp-rescue .
  if [ -d /r/vendor ]; then cp -r /r/vendor .; fi # already there after "composer install": nothing to download
  composer install --no-interaction --no-progress --quiet
  composer validate --strict --quiet
  echo "== PHPStan"
  vendor/bin/phpstan analyse --no-progress --memory-limit=2G
  echo "== PHP_CodeSniffer"
  vendor/bin/phpcs
  echo "ok     nothing found"
'
