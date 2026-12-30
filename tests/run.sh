#!/usr/bin/env bash
# The public tests of VigilWP Rescue. They need only Docker and a bash shell (on Windows: Git Bash), and take about a minute:
#
#   bash tests/run.sh             everything
#   bash tests/run.sh code        PHP 7.2 and PHP 8.6 can read every program; check.py notices a changed download
#   bash tests/run.sh old         a real site: WordPress 5.6, PHP 7.2, MariaDB
#   bash tests/run.sh new         a real site: WordPress 7.2, PHP 8.6, MariaDB
#   bash tests/run.sh sqlite      a real site: WordPress 7.2, PHP 8.4, SQLite
#   bash tests/run.sh connection  no network, but a small server that is slow, breaks off or lies: PHP 7.2 and PHP 8.6
#
# To test another copy of the plugin:  PLUGIN=/path/to/vigilwp-rescue bash tests/run.sh
#
# The sites are WordPress's own Docker images, named by their fingerprint, so that everybody tests the same thing. They live
# in containers that disappear at the end. The tool compares them with WordPress.org, so the computer must be online.
set -u
OLD=wordpress:5.6-php7.2-apache@sha256:e0c750a3b9fb4f4db5cd7485ec19fb4524e75cdeb566483cb13c6157935f63b7
NEW=wordpress:7.2-php8.6-apache@sha256:2458404f40501779c5d7951588bf92e029490e648b4914523ef75b9ff4e4dcf6
LITE=wordpress:7.2-php8.4-apache@sha256:0e2cddfaa14243973d6954a01d82f73e6c493cb350b4458a1a9230694118b311
MARIA=mariadb:11@sha256:73c35e8483b56390cc98f8d6d9840244bd03c929aea7109490641b9389a18088

export MSYS_NO_PATHCONV=1                                       # Git Bash must leave the paths inside the containers alone
real() { (cd "$1" && { pwd -W 2>/dev/null || pwd; }); }         # a path that Docker understands, also on Windows
here=$(real "$(dirname "${BASH_SOURCE[0]}")")
plugin=$(real "${PLUGIN:-$here/../vigilwp-rescue}") || exit 2
me=vigilwp-test-$$
clean_up() { # also when somebody presses Ctrl+C: only what this run has made
  docker ps -aq --filter "label=$me" | xargs -r docker rm -f >/dev/null 2>&1
  docker network ls -q --filter "label=$me" | xargs -r docker network rm >/dev/null 2>&1
}
trap clean_up EXIT
trap 'exit 130' INT TERM
# The site lives in memory (/tmp): faster than a disk, and gone afterwards.
php() { docker run --rm --label "$me" --user 33:33 --tmpfs /tmp:exec,mode=1777 -e TIMES -e DB="${DB:-}" ${NET:+--network "$NET"} ${ALONE:+--sysctl net.ipv4.ip_unprivileged_port_start=0 --add-host downloads.wordpress.org:127.0.0.1 --add-host api.wordpress.org:127.0.0.1} ${READY:+-v "$READY:/ready:ro" --network none} -v "$plugin:/w:ro" -v "$here:/t:ro" --entrypoint php "$@"; }

code() {
  local bad=0 python=python3 t
  php "$OLD" /t/code.php || bad=1
  php "$NEW" /t/code.php || bad=1
  "$python" -c '' 2>/dev/null || python=python
  t=$(mktemp -d)
  cp -r "$here/../check.py" "$plugin" "$t"
  if (cd "$t" && "$python" check.py --build good.zip && "$python" check.py good.zip) >/dev/null; then echo "ok     check.py: a true download is the same"; else echo "WRONG  check.py: a true download is not the same"; bad=1; fi
  echo >> "$t/vigilwp-rescue/cli.php"
  if (cd "$t" && "$python" check.py good.zip) >/dev/null; then echo "WRONG  check.py: does not notice one changed byte"; bad=1; else echo "ok     check.py: notices one changed byte"; fi
  rm -rf "$t"
  return $bad
}

site() { # name, image: a site with its own database server
  local n=$me-$1 bad=0
  docker network create --label "$me" "$n" >/dev/null || return 1
  docker run -d --rm --label "$me" --name "$n" --network "$n" --tmpfs /var/lib/mysql -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=wp -e MARIADB_USER=wp -e MARIADB_PASSWORD=wp "$MARIA" >/dev/null || bad=1
  [ $bad = 1 ] || NET=$n DB=$n php "$2" /t/site.php mysql || bad=1
  return $bad
}

connection() { # in these containers, WordPress.org is a small server of our own
  local bad=0 other log
  if [ -n "${READY:-}" ]; then ALONE=1 php "$NEW" /t/connection.php; return $?; fi # for broken.sh, which has already taken the network away
  log=$(mktemp)
  ALONE=1 NET=none php "$OLD" /t/connection.php > "$log" 2>&1 &
  other=$!
  ALONE=1 NET=none php "$NEW" /t/connection.php || bad=1
  wait $other || bad=1
  cat "$log"
  rm -f "$log"
  return $bad
}

part() {
  case $1 in
    code) code ;;
    old) site old "$OLD" ;;
    new) site new "$NEW" ;;
    connection) connection ;;
    sqlite) php "$LITE" /t/site.php sqlite ;;
    prepare) php "$LITE" /t/site.php prepare ;; # for broken.sh
    *) echo "There is no part called $1: code, old, new, sqlite, connection"; return 2 ;;
  esac
}

if [ $# = 1 ]; then part "$1"; exit $?; fi
logs=$(mktemp -d)
for p in code old new sqlite connection; do (part $p > "$logs/$p" 2>&1; echo $? > "$logs/$p.exit") & done
wait
bad=0
for p in code old new sqlite connection; do
  echo "== $p"
  cat "$logs/$p"
  [ "$(cat "$logs/$p.exit")" = 0 ] || bad=1
done
rm -rf "$logs"
echo
[ $bad = 0 ] && echo "ALL TESTS PASSED" || echo "A TEST FAILED"
exit $bad
