#!/usr/bin/env bash
# tests/run.sh <panel> (byteprint-teams ...) [part]: every test on a panel with a real node. The extension of this folder has to be installed there.
# The parts without a panel are in tests/alone.sh. It makes people and servers of its own (teamsx-) and takes only those away again.
cd "$(dirname "$0")/.." || exit 2
export MSYS_NO_PATHCONV=1
[ -n "$1" ] || { echo "usage: tests/run.sh <panel> [real|both|many]"; exit 2; }
box=$1-panel-1 bad=0 want=${2:-all}
docker exec "$box" sh -c 'rm -rf /tmp/teamsx; mkdir -p /tmp/teamsx' && tar -cf - tests php routes plans.json database resources extension.json | docker exec -i "$box" tar -C /tmp/teamsx -xf - || { echo "did not run, the files could not be copied"; exit 1; }
[ "$(docker exec "$box" sh -c 'for part in php routes resources database extension.json; do diff -r /tmp/teamsx/$part /app/extensions/teams/$part; done >/dev/null 2>&1 && echo yes')" = yes ] || { echo "did not run, $box has other code installed than this folder"; exit 1; }
for part in real both many; do
    [ "$want" = all ] || [ "$want" = "$part" ] || continue
    out=$(docker exec -u nginx "$box" timeout 2400 php "/tmp/teamsx/tests/$part.php" 2>&1); code=$?
    count=$(printf '%s\n' "$out" | tail -1 | sed -n -e 's/^\([0-9]*\) asked, 0 wrong$/\1/p')
    printf '%s\n' "$out" | grep '^  ('
    if [ "$code" = 0 ] && [ -n "$count" ]; then echo "$part: $count right"; else printf '%s\n' "$out" | head -80 | cut -c1-900; echo "$part: FAILED (code $code)"; bad=1; fi
done
docker exec -u nginx "$box" timeout 300 php /tmp/teamsx/tests/stand.php clean >/dev/null || { echo "clean: FAILED"; bad=1; }
docker exec "$box" rm -rf /tmp/teamsx
exit $bad
