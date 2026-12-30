#!/usr/bin/env bash
# Tests the tests: breaks a copy of the tool on purpose, in the ways listed in broken.php, and demands that run.sh notices each one.
#
#   bash tests/broken.sh          a few minutes, needs only Docker, like run.sh
set -u
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
image=$(sed -n 's/^OLD=//p' "$here/run.sh")
export MSYS_NO_PATHCONV=1
real() { (cd "$1" && { pwd -W 2>/dev/null || pwd; }); }
work=$(mktemp -d)
export READY=vigilwp-test-ready-$$ # a Docker volume with the healthy site
trap 'rm -rf "$work"; docker volume rm "$READY" >/dev/null 2>&1' EXIT
trap 'exit 130' INT TERM

# One folder for each broken copy, made by PHP itself.
docker run --rm -i -v "$(real "$here/.."):/r:ro" --entrypoint php "$image" -r '
  foreach ( array_values( $all = include "/r/tests/broken.php" ) as $i => $b ) {
    $code = file_get_contents( "/r/vigilwp-rescue/" . $b[0] );
    if ( 1 !== substr_count( $code, $b[1] ) ) { fwrite( STDERR, "broken.php is out of date: " . array_keys( $all )[ $i ] . "\n" ); exit( 1 ); }
    echo $i, "|", $b[0], "|", array_keys( $all )[ $i ], "|", $b[3], "|", isset( $b[4] ) ? $b[4] : "sqlite", "|", base64_encode( str_replace( $b[1], $b[2], $code ) ), "\n";
  }' > "$work/list" || exit 1

# First the tool as it is: it must pass. The same healthy site and the same originals then serve for every broken tool, without a
# network, so that a bad connection can't be taken for a tool that was caught.
docker volume create "$READY" >/dev/null
READY= bash "$here/run.sh" prepare 2> "$work/log" | docker run --rm -i --user 0 -v "$READY:/ready" --entrypoint sh "$image" -c 'cat > /ready/site.tar'
if [ "${PIPESTATUS[0]}" != 0 ]; then cat "$work/log"; echo "WRONG  the tool as it is does not pass"; exit 1; fi
echo "ok     the tool as it is passes"

try() { # number, file, what is broken, the test that must notice it, its part of run.sh, the broken program
  cp -r "$here/../vigilwp-rescue" "$work/$1"
  echo "$6" | base64 -d > "$work/$1/$2"
  if PLUGIN="$work/$1" bash "$here/run.sh" "$5" > "$work/$1.log" 2>&1 || ! grep -qF "WRONG  $4" "$work/$1.log"; then
    { echo "WRONG  not noticed as it should be: a tool that $3"; grep '^WRONG' "$work/$1.log"; } > "$work/$1.bad"
  else
    printf 'ok     noticed: a tool that %s\n         by: %s\n' "$3" "$4"
  fi
}

n=0
while IFS='|' read -r i file name by part code; do
  try "$i" "$file" "$name" "$by" "$part" "$code" < /dev/null &
  n=$((n + 1))
  [ $((n % 4)) = 0 ] && wait # four at a time
done < "$work/list"
wait
if [ "$n" -gt 5 ] && ! cat "$work"/*.bad 2>/dev/null; then echo "all $n broken tools were noticed"; else exit 1; fi
