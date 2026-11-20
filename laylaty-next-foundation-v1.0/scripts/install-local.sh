#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [ -e runtime ]; then echo 'runtime exists: refusing overwrite.' >&2; exit 1; fi
mkdir runtime
composer create-project 'laravel/laravel:^13.0' runtime/backend --no-interaction --no-scripts
(cd runtime/backend && composer require laravel/sanctum --no-interaction --no-scripts)
cp -a api-overlay/. runtime/backend/
cp backend.env.example runtime/backend/.env
(cd runtime/backend && composer dump-autoload --no-interaction)
cat <<'MSG'
Overlay installed with Sanctum package (no migrations run). Configure runtime/backend/.env (isolated TEST MySQL DB only) and then manually:
cd runtime/backend
php artisan key:generate
php artisan migrate
php artisan db:seed --class=FoundationSeeder
php artisan serve --host=127.0.0.1
In another terminal: cd frontend && npm install && npm run dev
MSG
