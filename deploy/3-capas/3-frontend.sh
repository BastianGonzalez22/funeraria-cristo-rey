#!/usr/bin/env bash
# =============================================================================
#  Funeraria Cristo Rey - CAPA 1: FRONTEND (Nginx)
#
#  Es la ÚNICA instancia abierta a internet. Entrega directamente los archivos
#  estáticos de la interfaz (CSS, JavaScript, imágenes) y reenvía todo lo demás
#  (páginas, formularios, PDF, fotos subidas) al backend por la red privada.
#
#  Primera vez:  sudo BACKEND=<IP privada del backend> bash deploy/3-capas/3-frontend.sh
#  Actualizar:   git pull && sudo bash deploy/3-capas/3-frontend.sh
# =============================================================================
set -euo pipefail

WEB_DIR=/var/www/funeraria-front
CONF_GUARDADA=/etc/funeraria-front.conf
PROYECTO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
export DEBIAN_FRONTEND=noninteractive

paso() { echo; echo "==> $*"; }
[ "$(id -u)" -eq 0 ] || { echo "Ejecute con sudo: sudo bash $0"; exit 1; }
[ -d "$PROYECTO/public" ] || { echo "Ejecute el script desde el repositorio clonado."; exit 1; }

BACKEND="${BACKEND:-}"
if [ -z "$BACKEND" ] && [ -f "$CONF_GUARDADA" ]; then
    BACKEND=$(grep '^BACKEND=' "$CONF_GUARDADA" | cut -d= -f2-)
fi
[ -n "$BACKEND" ] || { echo "Indique la IP privada del backend: sudo BACKEND=172.31.x.x bash $0"; exit 1; }
echo "BACKEND=$BACKEND" > "$CONF_GUARDADA"

paso "Instalando Nginx"
apt-get update -y
apt-get install -y nginx rsync curl

paso "Copiando la interfaz (CSS, JS, imágenes) a $WEB_DIR"
mkdir -p "$WEB_DIR"
# Nunca se copia código PHP ni archivos subidos: eso vive solo en el backend
rsync -a --delete \
    --exclude '*.php' --exclude '.htaccess' --exclude 'storage' \
    "$PROYECTO/public"/ "$WEB_DIR"/
chown -R www-data:www-data "$WEB_DIR"

paso "Configurando Nginx como proxy inverso hacia $BACKEND"
cat > /etc/nginx/sites-available/funeraria <<NGINX
upstream funeraria_backend {
    server $BACKEND:80;
    keepalive 16;
}

server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;
    root $WEB_DIR;
    server_tokens off;
    client_max_body_size 48m;

    # Archivos estáticos de la interfaz: los entrega el frontend
    location ~* \.(css|js|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|txt)\$ {
        try_files \$uri @backend;
        expires 7d;
        add_header Cache-Control "public";
        add_header X-Capa "frontend" always;
        access_log off;
    }

    # Fotos y comprobantes subidos: viven en el backend
    location ^~ /storage/ {
        proxy_pass http://funeraria_backend;
        include /etc/nginx/funeraria-proxy.conf;
    }

    # Todo lo demás (páginas, formularios, PDF): al backend
    location / {
        try_files \$uri @backend;
    }

    location @backend {
        proxy_pass http://funeraria_backend;
        include /etc/nginx/funeraria-proxy.conf;
    }
}
NGINX

cat > /etc/nginx/funeraria-proxy.conf <<'PROXY'
proxy_http_version 1.1;
proxy_set_header Connection "";
proxy_set_header Host $host;
proxy_set_header X-Real-IP $remote_addr;
proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
proxy_set_header X-Forwarded-Proto $scheme;
proxy_set_header X-Forwarded-Host $host;
proxy_connect_timeout 10s;
proxy_read_timeout 120s;
PROXY

rm -f /etc/nginx/sites-enabled/default
ln -sf /etc/nginx/sites-available/funeraria /etc/nginx/sites-enabled/funeraria
nginx -t
systemctl enable nginx >/dev/null
systemctl restart nginx

paso "Probando que el backend responde"
if curl -s -o /dev/null -m 10 -w '%{http_code}' "http://$BACKEND/up" | grep -q 200; then
    echo "Backend OK."
else
    echo "AVISO: el backend $BACKEND no respondió. Revise que el Security Group del backend"
    echo "permita el puerto 80 desde el Security Group del frontend."
fi

TOKEN=$(curl -s -m 3 -X PUT http://169.254.169.254/latest/api/token -H "X-aws-ec2-metadata-token-ttl-seconds: 60" || true)
IP=$(curl -s -m 3 -H "X-aws-ec2-metadata-token: $TOKEN" http://169.254.169.254/latest/meta-data/public-ipv4 || true)
echo
echo "=============================================================="
echo "  Frontend listo. El sistema se abre en: http://${IP:-<IP pública de esta instancia>}"
echo "  Backend (privado): $BACKEND"
echo "=============================================================="
