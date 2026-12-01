#!/usr/bin/env bash
# Despliega el portal a produccion (agent.codexpy.com, VPS Ferozo).
#
#   bash bin/deploy.sh
#
# Compila el frontend en la Mac (el servidor no tiene Node), sube el codigo con
# rsync a /home/codexpy/agent-app sin tocar .env, storage ni vendor, y en el
# servidor corre migraciones (rol dueño), RoleSeeder, limpia caches y reinicia
# Horizon. Si cambia composer.lock, corre composer install.
# Lee el acceso de .deploy.env (no versionado). El VPS bloquea la IP tras
# varias conexiones seguidas: todo usa una sola conexion (ControlMaster).
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
set -a
# shellcheck disable=SC1091
. ./.deploy.env
set +a
export SSHPASS="$DEPLOY_PASSWORD"

APP=/home/codexpy/agent-app
SSH_OPTS=(-p "$DEPLOY_PORT" -o ConnectTimeout=20 -o ControlMaster=auto
          -o "ControlPath=$HOME/.ssh/cm-%r@%h-%p" -o ControlPersist=120)

echo "==> Compilando el frontend"
npm run build >/dev/null

LOCK_HASH=$(shasum -a 256 composer.lock | cut -d' ' -f1)

echo "==> Subiendo el codigo"
sshpass -e rsync -az --delete \
  -e "ssh ${SSH_OPTS[*]}" \
  --include .env.example \
  --exclude .git --exclude .env --exclude '.env.*' --exclude .deploy.env \
  --exclude node_modules --exclude vendor --exclude storage \
  --exclude 'bootstrap/cache/*.php' --exclude public/hot --exclude public/storage \
  --exclude CLAUDE.md --exclude .DS_Store --exclude .phpunit.cache \
  ./ "$DEPLOY_USER@$DEPLOY_HOST:$APP/"

echo "==> Comandos en el servidor"
sshpass -e ssh "${SSH_OPTS[@]}" "$DEPLOY_USER@$DEPLOY_HOST" "LOCK_HASH=$LOCK_HASH bash -s" <<'REMOTO'
set -euo pipefail
APP=/home/codexpy/agent-app
PHP=/opt/php8-4/bin/php
export PHP_INI_SCAN_DIR=/opt/php8-4/etc/php.d:/home/codexpy/agent-php/conf.d

chown -R codexpy:codexpy "$APP"
find "$APP" -path "$APP/vendor" -prune -o -path "$APP/storage" -prune -o -type d -exec chmod 750 {} +
find "$APP" -path "$APP/vendor" -prune -o -path "$APP/storage" -prune -o -type f -exec chmod 640 {} +
find "$APP/public" -type d -exec chmod 755 {} +
find "$APP/public" -type f -exec chmod 644 {} +
chmod 711 "$APP"; chmod 750 "$APP/artisan"

# El docroot de Ferozo es otra carpeta con un enlace por cada entrada de
# public/ (menos index.php y .htaccess, que son propios del docroot). Crear
# los enlaces que falten, por ejemplo al sumar public/images/.
DOCROOT=/home/codexpy/public_html/agent
for ENTRADA in "$APP"/public/*; do
  NOMBRE="$(basename "$ENTRADA")"
  case "$NOMBRE" in index.php|.htaccess) continue ;; esac
  if [ ! -e "$DOCROOT/$NOMBRE" ]; then
    ln -s "$ENTRADA" "$DOCROOT/$NOMBRE"
    chown -h codexpy:codexpy "$DOCROOT/$NOMBRE"
    echo "Enlace nuevo en el docroot: $NOMBRE"
  fi
done
# Y borrar los enlaces que apuntan a archivos que ya no estan en public/.
find "$DOCROOT" -maxdepth 1 -xtype l -print -delete | sed 's/^/Enlace roto borrado: /'

cd "$APP"
art() { runuser -u codexpy -- env PHP_INI_SCAN_DIR="$PHP_INI_SCAN_DIR" "$PHP" artisan "$@"; }

if [ "$(cat storage/.composer-lock-hash 2>/dev/null)" != "$LOCK_HASH" ]; then
  echo "composer.lock cambio: composer install"
  runuser -u codexpy -- env PHP_INI_SCAN_DIR="$PHP_INI_SCAN_DIR" "$PHP" "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction
  echo "$LOCK_HASH" > storage/.composer-lock-hash
fi

art migrate --database=pgsql_owner --force
art db:seed --class=RoleSeeder --database=pgsql_admin --force
art optimize:clear >/dev/null
art config:cache >/dev/null
art route:cache >/dev/null
art view:cache >/dev/null
systemctl restart agent-horizon
systemctl is-active agent-horizon
REMOTO

echo "==> Verificando"
curl -s -o /dev/null -w "login: %{http_code}\n" "$DEPLOY_URL/login"
