#!/bin/sh

echo "Setting permissions and directories..."
mkdir -p /var/www/html/public/uploads/articles
mkdir -p /var/www/html/storage/app/public/uploads/articles
chmod -R 777 /var/www/html/storage /var/www/html/bootstrap/cache /var/www/html/public/uploads 2>/dev/null || true

# Recreate storage link safely (remove any old stale symlink first)
rm -rf /var/www/html/public/storage 2>/dev/null || true
php artisan storage:link --force || true

echo "Preparing SQLite database always as reliable local backup..."
mkdir -p /var/www/html/database
touch /var/www/html/database/database.sqlite
chmod 777 /var/www/html/database/database.sqlite 2>/dev/null || true
chmod 777 /var/www/html/database 2>/dev/null || true

echo "Clearing config cache to ensure latest database configuration..."
php artisan config:clear || true

echo "Running migrations on cloud PostgreSQL..."
php artisan migrate --force --database=pgsql 2>&1 || echo "WARNING: PostgreSQL migration failed"
php artisan migrate --force --database=sqlite 2>&1 || true

echo "Migrating existing SQLite data to cloud PostgreSQL if needed..."
php artisan db:migrate-sqlite-to-pgsql 2>&1 || true

echo "Seeding starter articles and admin users if needed..."
php artisan db:seed --class="Database\\Seeders\\DatabaseSeeder" --database=pgsql --force 2>&1 || true
php artisan db:seed --class="Database\\Seeders\\DatabaseSeeder" --database=sqlite --force 2>&1 || true

echo "Ensuring full Hindi and Hinglish translations for all articles..."
php artisan articles:fix-translations 2>&1 || true

chmod -R 777 /var/www/html/database /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true

echo "Caching configuration and routes..."
php artisan config:cache || true
php artisan route:cache || true
php artisan view:cache || true

echo "Starting Cricbuzz Live Score Engine on port 6020..."
nohup sh -c 'cd /var/www/html/score-engine && exec python3 -m uvicorn app:app --host 127.0.0.1 --port 6020 --workers 1' </dev/null >/var/www/html/storage/logs/score-engine.log 2>&1 &

echo "Starting MediaMTX WebRTC & HLS Live Streaming Server on port 8889/8888..."
if [ ! -f /var/www/html/bin/mediamtx ]; then
    echo "Downloading MediaMTX v1.21.4..."
    mkdir -p /var/www/html/bin
    curl -s -L -A 'Mozilla/5.0' https://github.com/bluenviron/mediamtx/releases/download/v1.21.4/mediamtx_v1.21.4_linux_amd64.tar.gz | tar -xz -C /var/www/html/bin/ mediamtx 2>/dev/null || true
    chmod +x /var/www/html/bin/mediamtx 2>/dev/null || true
fi
if [ -f /var/www/html/bin/mediamtx ]; then
    echo "Launching MediaMTX process..."
    /var/www/html/bin/mediamtx /var/www/html/mediamtx.yml > /var/www/html/storage/logs/mediamtx.log 2>&1 &
fi
