#!/usr/bin/env bash
set -euo pipefail

DOMAIN_ROOT="${1:-/home/u169077025/domains/apigalaxytesting271126.trpl25.com}"
REPO_URL="${2:-https://github.com/GalaxyWaterparkJogja/Galaxy-Waterpark-Web.git}"
BRANCH="${3:-main}"

REPO_DIR="${DOMAIN_ROOT}/repo"
APP_DIR="${DOMAIN_ROOT}/laravel-app"
PUBLIC_DIR="${DOMAIN_ROOT}/public_html"

echo "==> Updating repo from ${REPO_URL} (${BRANCH})..."
if [ ! -d "${REPO_DIR}/.git" ]; then
  git clone --depth 1 --branch "${BRANCH}" "${REPO_URL}" "${REPO_DIR}"
else
  git -C "${REPO_DIR}" fetch --depth 1 origin "${BRANCH}"
  git -C "${REPO_DIR}" checkout -B "${BRANCH}" "origin/${BRANCH}"
  git -C "${REPO_DIR}" reset --hard "origin/${BRANCH}"
fi

echo "==> Syncing backend source into ${APP_DIR} (preserving .env, storage, vendor)..."
mkdir -p "${APP_DIR}"
rsync -a --delete \
  --exclude='.env' \
  --exclude='vendor/' \
  --exclude='storage/' \
  --exclude='database/*.sqlite*' \
  --exclude='bootstrap/cache/*.php' \
  "${REPO_DIR}/backend/" "${APP_DIR}/"

echo "==> Syncing Hostinger public_html bridge..."
mkdir -p "${PUBLIC_DIR}"
cp "${REPO_DIR}/deploy/hostinger/public_html/index.php" "${PUBLIC_DIR}/index.php"
cp "${REPO_DIR}/deploy/hostinger/public_html/.htaccess" "${PUBLIC_DIR}/.htaccess"
cp "${REPO_DIR}/backend/public/favicon.ico" "${PUBLIC_DIR}/favicon.ico"
cp "${REPO_DIR}/backend/public/robots.txt" "${PUBLIC_DIR}/robots.txt"
rm -f "${PUBLIC_DIR}/default.php"

cd "${APP_DIR}"

if [ ! -f ".env" ]; then
  echo "ERROR: ${APP_DIR}/.env missing. Create it from deploy/hostinger/backend.env.production.template first."
  exit 1
fi

echo "==> Installing Composer production dependencies..."
composer install --no-dev --optimize-autoloader --no-interaction

mkdir -p \
  storage/app/private \
  storage/app/public \
  storage/framework/cache/data \
  storage/framework/sessions \
  storage/framework/views \
  storage/logs \
  bootstrap/cache

chmod -R 775 storage bootstrap/cache
chmod 600 .env

echo "==> Refreshing storage symlinks (manual ln -sfn because PHP symlink() is disabled)..."
ln -sfn "${APP_DIR}/storage/app/public" "${PUBLIC_DIR}/storage"
ln -sfn "${APP_DIR}/storage/app/public" "${APP_DIR}/public/storage"

echo "==> Running migrations (non-destructive)..."
php artisan migrate --force

echo "==> Refreshing Laravel caches..."
php artisan optimize:clear
php artisan config:cache
php artisan route:cache

echo "==> Revalidating frontend public ISR cache..."
php artisan public-cache:revalidate --allow-unconfigured || echo "WARNING: Frontend public cache revalidation failed."

echo "==> Backend update complete."
