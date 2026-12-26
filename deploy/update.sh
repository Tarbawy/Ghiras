#!/usr/bin/env bash
# Ghiras — kemaskini di Raspberry Pi selepas perubahan ditolak ke GitHub.
# Guna (sebagai pengguna anda sendiri, bukan root): cd /var/www/ghiras && bash deploy/update.sh
# Nota: perubahan tempatan pada fail yang dijejak git akan ditimpa. .env dan storage/ tidak disentuh.
set -euo pipefail
umask 002

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="${PHP_BIN:-php8.6}"
COMPOSER="${COMPOSER_BIN:-$(command -v composer || echo /usr/local/bin/composer)}"
BRANCH="${BRANCH:-main}"

cd "$APP_DIR"
echo "🌱 Ghiras: mengemaskini di $APP_DIR (cabang $BRANCH, $($PHP -r 'echo PHP_VERSION;'))"

$PHP artisan down --retry=15 || true
trap '$PHP artisan up || true' EXIT

git fetch --quiet origin "$BRANCH"
git reset --hard "origin/$BRANCH"

$PHP "$COMPOSER" install --no-dev --no-interaction --prefer-dist --optimize-autoloader --quiet
$PHP artisan migrate --force
$PHP artisan db:seed --force
$PHP artisan optimize:clear >/dev/null
$PHP artisan config:cache
$PHP artisan route:cache
$PHP artisan view:cache

$PHP artisan up
trap - EXIT
# Terjemahan al-Quran (pilihan): dimuat turun sekali sahaja; kegagalan tidak menjejaskan kemaskini
$PHP artisan ghiras:terjemahan --jika-tiada || echo "⚠️  Terjemahan belum dimuat turun. Cuba lagi kemudian: $PHP artisan ghiras:terjemahan"
echo "✅ Selesai. Jika perlu, muat semula PHP-FPM: sudo systemctl reload php8.6-fpm"
