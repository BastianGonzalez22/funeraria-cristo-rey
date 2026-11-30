#!/usr/bin/env bash
# =============================================================================
#  Funeraria Cristo Rey - CAPA 2: BACKEND (Laravel + Apache + PHP 8.3)
#  La base de datos está en Amazon RDS (MariaDB), sin acceso público.
#
#  Primera vez (instancia nueva o la instancia antigua que tenía todo junto):
#    sudo DB_HOST=<endpoint RDS> DB_USER=admin DB_PASS=<clave> bash deploy/3-capas/2-backend.sh
#
#  Si esta instancia ya tenía la base de datos local (despliegue antiguo en 1 sola
#  instancia) y quiere llevarse los datos a RDS, agregue MIGRAR=1:
#    sudo DB_HOST=... DB_USER=admin DB_PASS=... MIGRAR=1 bash deploy/3-capas/2-backend.sh
#
#  Actualizar después (git pull): sudo bash deploy/3-capas/2-backend.sh
#  Opcional: FRONT_URL=http://<IP pública del frontend>
# =============================================================================
set -euo pipefail

APP_DIR=/var/www/funeraria
PROYECTO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DB_NAME=funeraria_cristo_rey
DB_USER="${DB_USER:-admin}"
DB_HOST="${DB_HOST:-}"
DB_PASS="${DB_PASS:-}"
MIGRAR="${MIGRAR:-0}"
FRONT_URL="${FRONT_URL:-}"
export DEBIAN_FRONTEND=noninteractive
export COMPOSER_ALLOW_SUPERUSER=1

paso() { echo; echo "==> $*"; }
artisan() { sudo -u www-data php "$APP_DIR/artisan" "$@"; }
[ "$(id -u)" -eq 0 ] || { echo "Ejecute con sudo: sudo bash $0"; exit 1; }
[ -f "$PROYECTO/artisan" ] || { echo "Ejecute el script desde el repositorio clonado."; exit 1; }

poner_env() {
    if grep -q "^$1=" "$APP_DIR/.env"; then
        sed -i "s|^$1=.*|$1=$2|" "$APP_DIR/.env"
    else
        echo "$1=$2" >> "$APP_DIR/.env"
    fi
}
leer_env() { grep "^$1=" "$APP_DIR/.env" 2>/dev/null | cut -d= -f2- || true; }

PRIMERA_VEZ=0
[ -f "$APP_DIR/.env" ] || PRIMERA_VEZ=1
if [ "$PRIMERA_VEZ" -eq 1 ] && { [ -z "$DB_HOST" ] || [ -z "$DB_PASS" ]; }; then
    echo "Primera instalación: indique el endpoint de RDS, el usuario maestro y su contraseña."
    echo "  sudo DB_HOST=funeraria.xxxx.us-east-1.rds.amazonaws.com DB_USER=admin DB_PASS=xxxx bash $0"
    exit 1
fi

# --- 1. Swap (Composer en t3.micro) ---
if ! swapon --show | grep -q .; then
    paso "Creando 1 GB de swap"
    fallocate -l 1G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
    grep -q '/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

# --- 2. Paquetes (sin servidor de BD: solo el cliente, para verificar y migrar) ---
paso "Instalando Apache, PHP 8.3 y Composer"
apt-get update -y
apt-get install -y apache2 mariadb-client unzip rsync curl \
    php8.3 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml \
    php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath php8.3-intl composer

cat > /etc/php/8.3/apache2/conf.d/99-funeraria.ini <<'INI'
upload_max_filesize = 8M
post_max_size = 48M
memory_limit = 256M
max_execution_time = 60
date.timezone = America/Santiago
expose_php = Off
INI

# --- 3. Código ---
paso "Copiando el código a $APP_DIR"
mkdir -p "$APP_DIR"
rsync -a --delete \
    --exclude '.env' --exclude 'vendor/' \
    --exclude 'storage/app/' --exclude 'storage/logs/' --exclude 'storage/framework/' \
    --exclude 'public/storage' --exclude '.git/' \
    "$PROYECTO"/ "$APP_DIR"/
mkdir -p "$APP_DIR"/storage/{app/public,app/private,logs} \
         "$APP_DIR"/storage/framework/{cache/data,sessions,views} \
         "$APP_DIR"/bootstrap/cache

if [ "$PRIMERA_VEZ" -eq 1 ]; then
    cp "$APP_DIR/.env.example" "$APP_DIR/.env"
    poner_env APP_ENV production
    poner_env APP_DEBUG false
    poner_env LOG_LEVEL warning
fi

# --- 4. Conexión a la instancia de base de datos ---
if [ -n "$DB_HOST" ]; then
    paso "Apuntando Laravel a la base de datos RDS $DB_HOST"
    poner_env DB_CONNECTION mysql
    poner_env DB_HOST "$DB_HOST"
    poner_env DB_PORT 3306
    poner_env DB_DATABASE "$DB_NAME"
    poner_env DB_USERNAME "$DB_USER"
    poner_env DB_PASSWORD "$DB_PASS"
fi
[ -n "$FRONT_URL" ] && poner_env APP_URL "$FRONT_URL"

H=$(leer_env DB_HOST); U=$(leer_env DB_USERNAME); P=$(leer_env DB_PASSWORD)
paso "Probando la conexión con RDS ($H:3306)"
if ! mysql -h "$H" -u "$U" -p"$P" -e "SELECT VERSION()" >/dev/null; then
    echo "No se pudo conectar a RDS en $H."
    echo "Revise: endpoint correcto, usuario y contraseña maestra, que la base esté"
    echo "en estado 'Disponible', y que el Security Group de RDS permita el puerto"
    echo "3306 desde el Security Group de este backend (sg-backend)."
    exit 1
fi
mysql -h "$H" -u "$U" -p"$P" -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
echo "Conexión OK. Base: $DB_NAME"

# --- 5. Migrar los datos de la BD local antigua (opcional) ---
if [ "$MIGRAR" = "1" ]; then
    if systemctl is-active --quiet mariadb && mysql -e "USE $DB_NAME" 2>/dev/null; then
        paso "Copiando los datos de la base local a RDS"
        mysqldump --single-transaction "$DB_NAME" > /root/respaldo-bd-local-$(date +%F).sql
        mysql -h "$H" -u "$U" -p"$P" "$DB_NAME" < /root/respaldo-bd-local-$(date +%F).sql
        paso "Deteniendo el MariaDB local (ya no se usa; queda un respaldo en /root)"
        systemctl disable --now mariadb
    else
        echo "No hay una base local '$DB_NAME' que migrar; se continúa."
    fi
fi

# --- 6. Dependencias, permisos y Laravel ---
paso "Instalando dependencias con Composer"
cd "$APP_DIR"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
chown -R www-data:www-data "$APP_DIR"
chmod 640 "$APP_DIR/.env"
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod 775 {} +

[ -n "$(leer_env APP_KEY)" ] || artisan key:generate --force
TABLAS=$(mysql -h "$H" -u "$U" -p"$P" -N -e "SHOW TABLES LIKE 'usuarios'" "$DB_NAME")
if [ -z "$TABLAS" ]; then
    paso "Base vacía: creando tablas y datos de prueba"
    artisan migrate --seed --force
else
    paso "Aplicando migraciones nuevas (sin borrar datos)"
    artisan migrate --force
fi
[ -L "$APP_DIR/public/storage" ] || artisan storage:link
artisan config:clear >/dev/null
artisan cache:clear >/dev/null || true
artisan config:cache
artisan route:cache
artisan view:cache

# --- 7. Apache ---
paso "Configurando Apache"
cat > /etc/apache2/sites-available/funeraria.conf <<APACHE
<VirtualHost *:80>
    ServerName funeraria-backend
    DocumentRoot $APP_DIR/public
    Header always set X-Capa "backend"

    <Directory $APP_DIR/public>
        AllowOverride All
        Require all granted
        Options -Indexes +FollowSymLinks
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/funeraria-error.log
    CustomLog \${APACHE_LOG_DIR}/funeraria-access.log combined
</VirtualHost>
APACHE
a2enmod rewrite headers >/dev/null
a2dissite 000-default >/dev/null 2>&1 || true
a2ensite funeraria >/dev/null
sed -i 's/^ServerTokens .*/ServerTokens Prod/; s/^ServerSignature .*/ServerSignature Off/' /etc/apache2/conf-available/security.conf
apache2ctl configtest
systemctl enable apache2 >/dev/null
systemctl restart apache2

echo
echo "=============================================================="
echo "  Backend listo."
echo "  IP PRIVADA de esta instancia: $(hostname -I | awk '{print $1}')"
echo "  Úsela en el frontend:"
echo "  sudo BACKEND=$(hostname -I | awk '{print $1}') bash deploy/3-capas/3-frontend.sh"
echo "  Usuarios de prueba: admin@cristorey.cl / CristoRey2026"
echo "=============================================================="
