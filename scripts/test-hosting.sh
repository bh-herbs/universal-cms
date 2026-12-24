#!/usr/bin/env bash
# Installs the release zip on an imitation of shared hosting in three ways and checks each site in a browser.
# Usage: scripts/build-release.sh && scripts/build-modules.sh && scripts/test-hosting.sh
# The containers keep running afterwards: docker compose -f docker/hosting/compose.yml stop
set -euo pipefail
export MSYS_NO_PATHCONV=1

cd "$(dirname "$0")/.."
ZIP="$(ls -t build/universal-cms-*.zip | head -1)"
COMPOSE=(docker compose -f docker/hosting/compose.yml)
echo "Testing $ZIP"

# A new container each time: an empty /home, like a new hosting account.
"${COMPOSE[@]}" up -d --build --wait --force-recreate --renew-anon-volumes >/dev/null 2>&1

"${COMPOSE[@]}" exec -T mysql mysql -uroot -proot 2>/dev/null <<'SQL'
CREATE DATABASE cms_root;   CREATE USER cms_root   IDENTIFIED BY 'secret'; GRANT ALL ON cms_root.*   TO cms_root;
CREATE DATABASE cms_public; CREATE USER cms_public IDENTIFIED BY 'secret'; GRANT ALL ON cms_public.* TO cms_public;
CREATE DATABASE cms_folder; CREATE USER cms_folder IDENTIFIED BY 'secret'; GRANT ALL ON cms_folder.* TO cms_folder;
SQL

# "Upload and extract" in the file manager: nothing else is done on the server.
"${COMPOSE[@]}" exec -T web sh -c 'cat > /tmp/cms.zip; mkdir -p /home/root /home/public /home/folder /home/lite; chown www-data /home/*' < "$ZIP"
"${COMPOSE[@]}" exec -T -u www-data web sh -c '
    for d in root public folder lite; do unzip -q /tmp/cms.zip -d /home/$d & done; wait
    mv /home/folder/universal-cms /home/folder/cms; echo "Another site" > /home/folder/index.html'

declare -A SITES=([cms_root]=http://root.test [cms_public]=http://public.test [cms_folder]=http://folder.test/cms)
status=0

run() { # run <script> <log suffix>: all three sites at once
    local pids=() db
    for db in "${!SITES[@]}"; do
        "${COMPOSE[@]}" exec -T browser python "/tests/$1" "${SITES[$db]}" "$db" > "build/hosting-$db-$2.log" 2>&1 & pids+=($!)
    done
    for pid in "${pids[@]}"; do wait "$pid" || status=1; done
    for db in "${!SITES[@]}"; do echo "== ${SITES[$db]}, $2"; if tail -1 "build/hosting-$db-$2.log" | grep -qE 'all passed|nothing leaks'; then tail -1 "build/hosting-$db-$2.log"; else cat "build/hosting-$db-$2.log"; fi; done
}

run scenario.py browser

# Updates of the CMS: http://folder.test/cms has MySQL and the data of the scenario above, http://lite.test is new and has SQLite.
update() { "${COMPOSE[@]}" exec -T browser python /tests/update.py "$@" 2>&1; }
( update http://folder.test/cms failing && update http://folder.test/cms success ) > build/hosting-update-mysql.log & updates=($!)
( update http://lite.test killed && update http://lite.test left \
    && "${COMPOSE[@]}" exec -T -u www-data -w /home/lite/universal-cms/storage/app/cms-update web php -r '
        $s = json_decode(file_get_contents("state.json"), true); $s["heartbeat"] -= 16 * 60; file_put_contents("state.json", json_encode($s));' \
    && update http://lite.test abandoned && update http://lite.test success ) > build/hosting-update-sqlite.log & updates+=($!)

echo "== Modules from build/modules on http://public.test"
"${COMPOSE[@]}" exec -T browser python /tests/modules.py http://public.test > build/hosting-modules.log 2>&1 || status=1
if tail -1 build/hosting-modules.log | grep -q 'all passed'; then grep -E ' s\)|all passed' build/hosting-modules.log; else cat build/hosting-modules.log; fi

echo "== cron: schedule:run repeats the notifications"
"${COMPOSE[@]}" exec -T -u www-data -w /home/public/universal-cms web sh -c 'php artisan cms:module enable forms >/dev/null'
"${COMPOSE[@]}" exec -T mysql mysql -uroot -proot -N cms_public -e "UPDATE form_submissions SET notify_at = '2020-01-01' ORDER BY id LIMIT 1" 2>/dev/null
"${COMPOSE[@]}" exec -T -u www-data -w /home/public/universal-cms web sh -c 'php artisan schedule:run' > build/hosting-cron.log 2>&1 || status=1
attempts="$("${COMPOSE[@]}" exec -T mysql mysql -uroot -proot -N cms_public -e "SELECT notify_attempts FROM form_submissions ORDER BY id LIMIT 1" 2>/dev/null | tr -d '\r')"
if [ "$attempts" = 2 ]; then echo "ok    the second attempt is made"; else echo "FAIL  attempts: $attempts"; cat build/hosting-cron.log; status=1; fi
"${COMPOSE[@]}" exec -T -u www-data -w /home/public/universal-cms web sh -c 'php artisan cms:module disable forms >/dev/null'

for pid in "${updates[@]}"; do wait "$pid" || status=1; done
for db in mysql sqlite; do echo "== Updates of the CMS, $db"; grep -E 'FAIL|all passed|failed| s\)|Error' "build/hosting-update-$db.log" || { cat "build/hosting-update-$db.log"; status=1; }; done

# Files an attacker would love to find or run.
"${COMPOSE[@]}" exec -T -u www-data web sh -c '
    for site in /home/root/universal-cms /home/public/universal-cms /home/folder/cms; do
        echo bait-secret > $site/storage/app/bait.txt; echo bait-secret >> $site/storage/logs/laravel.log
        for f in bait.php bait.PHP bait.phtml bait.phar bait.php7 bait.php.jpg bait.jpg.php; do echo "<?php echo \"bait-executed-\".(40+2);" > $site/public/uploads/$f; done
        echo "<svg xmlns=\"http://www.w3.org/2000/svg\"><script>alert(1)</script></svg>" > $site/public/uploads/bait.svg
    done'
run protection.py protection

echo "== Without mod_rewrite"
"${COMPOSE[@]}" exec -T web sh -c 'a2dismod -f rewrite && apache2ctl graceful' >/dev/null 2>&1; sleep 2
"${COMPOSE[@]}" exec -T browser python /tests/protection.py http://root.test > build/hosting-no-rewrite.log 2>&1 || status=1
"${COMPOSE[@]}" exec -T browser python /tests/protection.py http://folder.test/cms >> build/hosting-no-rewrite.log 2>&1 || status=1
grep -E 'FAIL|nothing leaks|problems' build/hosting-no-rewrite.log || true
"${COMPOSE[@]}" exec -T web sh -c 'a2enmod rewrite && apache2ctl graceful' >/dev/null 2>&1

echo "== The heaviest requests: MB, ms, address"
"${COMPOSE[@]}" exec -T web sh -c 'sort -rn /tmp/memory.log | awk -F"\t" "!seen[\$3]++" | head -6; echo "slowest:"; sort -t"$(printf "\t")" -k2 -rn /tmp/memory.log | head -3'

echo "== PHP errors"
errors="$("${COMPOSE[@]}" logs web 2>&1 | grep -E 'PHP (Fatal|Warning|Parse)|Allowed memory|Maximum execution' || true; "${COMPOSE[@]}" exec -T web sh -c 'grep -hE "\.(ERROR|CRITICAL|EMERGENCY)" /home/*/*/storage/logs/laravel.log' || true)"
if [ -n "$errors" ]; then echo "$errors" | cut -c1-400 | sort | uniq -c | head -20; status=1; else echo none; fi

exit $status
