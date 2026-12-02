#!/usr/bin/env sh
set -eu

cd "$(dirname "$0")"

if [ ! -f .env ]; then
    cp .env.example .env
    echo ".env created from .env.example (development values only)."
fi

docker compose up -d --build

printf 'Waiting for the application container...\n'
i=0
while [ "$i" -lt 60 ]; do
    if docker compose exec -T app php -r 'exit(is_file("vendor/autoload.php") ? 0 : 1);' >/dev/null 2>&1; then
        break
    fi
    i=$((i + 1))
    sleep 2
done
if [ "$i" -eq 60 ]; then
    echo "Application container did not become ready." >&2
    exit 1
fi

printf 'Waiting for MySQL...\n'
i=0
while [ "$i" -lt 30 ]; do
    if docker compose exec -T db mysqladmin ping --silent >/dev/null 2>&1; then
        break
    fi
    i=$((i + 1))
    sleep 2
done
if [ "$i" -eq 30 ]; then
    echo "MySQL did not become ready." >&2
    exit 1
fi

docker compose exec -T app php bin/console doctrine:migrations:migrate --no-interaction

CITIES=$(docker compose exec -T app php bin/console doctrine:query:sql 'SELECT COUNT(*) AS n FROM city' --no-interaction 2>/dev/null | grep -Eo '[0-9]+' | tail -n 1 || true)
if [ "${CITIES:-0}" = "0" ]; then
    printf 'Loading demo data...\n'
    docker compose exec -T app php bin/console doctrine:fixtures:load --no-interaction
else
    printf 'Demo data already loaded (%s cities); skipping fixtures.\n' "$CITIES"
fi

printf '\nReady: http://localhost:8000\n'
printf 'Back office: http://localhost:8000/admin/fr\n'
printf 'Demo accounts: admin@covoiturage.local / adminpass, other accounts / userpass\n'
