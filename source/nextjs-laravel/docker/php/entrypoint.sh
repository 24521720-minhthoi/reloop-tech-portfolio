#!/bin/sh
set -eu

# The project stays editable on Windows. Only dependencies live in a Linux
# volume, avoiding host filesystem round-trips for every Composer include.
source_vendor=/var/www/host-vendor
target_vendor=/var/www/html/vendor
marker="$target_vendor/.reloop-host-fingerprint"

if [ ! -f "$source_vendor/autoload.php" ] || [ ! -f "$source_vendor/composer/installed.php" ]; then
    echo "Composer dependencies are missing in ./vendor. Run composer install on the host, then restart the app." >&2
    exit 1
fi

fingerprint=$(cat /var/www/html/composer.lock "$source_vendor/composer/installed.php" "$source_vendor/composer/autoload_classmap.php" | sha256sum | cut -d ' ' -f 1)
cached_fingerprint=$(cat "$marker" 2>/dev/null || true)

if [ "$fingerprint" != "$cached_fingerprint" ] || [ ! -f "$target_vendor/autoload.php" ]; then
    echo "Syncing Composer dependencies into the Docker volume (first start or dependencies changed)..."
    cp -a "$source_vendor/." "$target_vendor/"
    printf '%s\n' "$fingerprint" > "$marker"
    echo "Composer dependency volume ready."
fi

exec docker-php-entrypoint "$@"
