#!/usr/bin/env bash
#
# @author Lachlan de Waard <lachlan.00@gmail.com>
# @copyright Lachlan de Waard 2026
#
# Start a long-lived Nextcloud test server with the Music app in a Docker container, for running the
# Behat (acceptance) tests from the host repeatedly. Unlike run-all-tests-docker.sh, the container is
# kept running and is not removed afterwards.
#
# The setup is the same: Nextcloud with SQLite, the Music app copied in, the user "ampache" with the
# Ampache API key "ampache", and the test audio scanned into the library. The server then listens on
# http://localhost:$PORT, which is where tests/behat.yml.ci_tests points.
#
# Usage:
#   tests/start-test-server-docker.sh          start (or restart) the server, wait until it is ready
#   tests/start-test-server-docker.sh sync     copy the app sources from the working tree into the running server
#   tests/start-test-server-docker.sh stop     stop and remove the container
#
# Environment: NC_VERSION (default 31.0.12), PORT (default 8888), NAME (default nc-music-test)
#
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
NC_VERSION="${NC_VERSION:-31.0.12}"
PORT="${PORT:-8888}"
NAME="${NAME:-nc-music-test}"
APP_DIR=/tmp/oc_music_ci/server/apps/music

case "${1:-start}" in
stop)
    docker rm -f "$NAME"
    exit 0
    ;;
sync)
    # The source tree is mounted read-only, the app inside the server is a copy. Only the PHP side of the
    # app matters for the API tests, so the vendored dependencies and the test tree are left alone.
    docker exec "$NAME" bash -c "cd /music-src && cp -r appinfo lib templates l10n 3rdparty $APP_DIR/"
    echo "Synced the app sources to $NAME"
    exit 0
    ;;
start) ;;
*)
    echo "Unknown command '$1'"
    exit 1
    ;;
esac

docker rm -f "$NAME" > /dev/null 2>&1 || true

echo "==> Starting test server '$NAME' (Nextcloud $NC_VERSION, SQLite) on port $PORT"

docker run -d --name "$NAME" \
    -p "$PORT:8888" \
    -v "$PROJECT_ROOT":/music-src:ro \
    -e NC_VERSION="$NC_VERSION" \
    php:8.2-cli \
    bash -c '
set -euo pipefail

apt-get update -qq > /dev/null 2>&1
apt-get install -y -qq git unzip wget sqlite3 \
    libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libicu-dev libgmp-dev > /dev/null 2>&1
docker-php-ext-configure gd --with-freetype --with-jpeg > /dev/null 2>&1
docker-php-ext-install zip gd intl gmp bcmath pcntl > /dev/null 2>&1
echo "memory_limit=512M" > /usr/local/etc/php/conf.d/memory.ini
echo "[setup] system packages installed"

curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer > /dev/null 2>&1

mkdir -p /tmp/oc_music_ci && cd /tmp/oc_music_ci
wget -q "https://download.nextcloud.com/server/releases/nextcloud-${NC_VERSION}.zip"
unzip -q "nextcloud-${NC_VERSION}.zip"
mv nextcloud server
echo "[setup] Nextcloud $NC_VERSION downloaded"

cp -r /music-src server/apps/music
# the host may have installed its own dependencies and caches into the tree
rm -rf server/apps/music/vendor server/apps/music/node_modules server/apps/music/.git server/apps/music/.php-cs-fixer.cache
cd server/apps/music
composer install --no-interaction --prefer-dist --quiet
cd /tmp/oc_music_ci/server

mkdir -p /tmp/oc_music_ci/data
touch config/CAN_INSTALL
php occ maintenance:install --database-name owncloud --database-user oc_autotest \
    --admin-user admin --admin-pass admin123 --database sqlite --database-pass=oc_autotest \
    --data-dir=/tmp/oc_music_ci/data > /dev/null
OC_PASS=ampache123456 php occ user:add ampache --password-from-env > /dev/null
php occ config:system:set loglevel --type=integer --value=1 > /dev/null
php occ config:system:set trusted_domains 1 --value=localhost:'"$PORT"' > /dev/null
php occ app:enable music --force
echo "[setup] Music app enabled"

./apps/music/tests/scripts/downloadTestData.sh /tmp/oc_music_ci/data/ampache > /dev/null
php occ user:setting ampache music path /testcontent/
php occ files:scan ampache > /dev/null
php occ music:scan ampache > /dev/null
echo "[setup] test content scanned"

sqlite3 /tmp/oc_music_ci/data/owncloud.db \
    "INSERT INTO oc_music_ampache_users (user_id, hash) VALUES ('"'"'ampache'"'"', '"'"'3e60b24e84cfa047e41b6867efc3239149c54696844fd3a77731d6d8bb105f18'"'"');"
echo "[setup] API key created"

echo "[setup] READY"
exec php -S 0.0.0.0:8888 -t /tmp/oc_music_ci/server
' > /dev/null

echo "==> Waiting for the setup to finish (this takes several minutes the first time)"
until docker logs "$NAME" 2>&1 | grep -q '\[setup\] READY'; do
    if [ "$(docker inspect -f '{{.State.Running}}' "$NAME")" != "true" ]; then
        echo "The container stopped before it was ready:"
        docker logs "$NAME" 2>&1 | tail -30
        exit 1
    fi
    sleep 5
done
echo "==> Ready: http://localhost:$PORT (user ampache, Ampache API key 'ampache')"
