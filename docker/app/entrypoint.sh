#!/bin/sh
# Start script of the PMS app container (compose.yaml). Apache runs PHP as www-data, but `docker compose exec`
# runs as root, so artisan commands and tests can leave root-owned folders in storage/ (for example the file cache),
# which www-data then cannot write to: pages and the hub webhook fail with "Failed to open stream".
# Give those back to www-data on every start; only entries with another owner are touched, so it stays quick.
cd /var/www/html || exit 1
for dir in storage bootstrap/cache; do
    [ -d "$dir" ] && find "$dir" ! -user www-data -exec chown www-data:www-data {} +
done

exec docker-php-entrypoint "$@"
