#!/usr/bin/env bash
# Boş Ubuntu 24.04 sunucuyu bir mağaza sitesine hazırlar (Faz 20.9). Tekrar çalıştırılabilir; var olanı değiştirmez.
#
#   sudo bash deploy/provision-ubuntu.sh --domain=ornek.com --site=tesbih [--php=8.3] [--ssl --email=yonetici@ornek.com] [--dry-run]
#
# Kurar: nginx, PHP-FPM + eklentiler, Composer, Node.js (nvm, .nvmrc), MySQL, Redis, supervisor, certbot, ufw.
# Oluşturur: sistem kullanıcısı, {SITE_PATH}/{releases,shared}, MySQL veritabanı + kullanıcı (rastgele parola),
#            nginx sunucu bloğu, Horizon supervisor programı, zamanlayıcı cron. Parolalar /root/{site}-credentials (0600).
# Sonra: kodu releases/ altına alın (deploy/deploy.sh ya da git clone), ardından docs/INSTALL.md.
set -euo pipefail

DOMAIN=""; SITE=""; PHP="8.3"; SSL=0; EMAIL=""; DRY=0; USER_NAME="store"
for arg in "$@"; do
  case "$arg" in
    --domain=*) DOMAIN="${arg#*=}" ;;
    --site=*) SITE="${arg#*=}" ;;
    --php=*) PHP="${arg#*=}" ;;
    --user=*) USER_NAME="${arg#*=}" ;;
    --ssl) SSL=1 ;;
    --email=*) EMAIL="${arg#*=}" ;;
    --dry-run) DRY=1 ;;
    -h|--help) sed -n '2,11p' "$0"; exit 0 ;;
    *) echo "Bilinmeyen seçenek: $arg" >&2; exit 2 ;;
  esac
done

[[ "$DOMAIN" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || { echo "--domain=alan-adi.com gerekli" >&2; exit 2; }
[[ "$SITE" =~ ^[a-z0-9][a-z0-9-]{1,19}$ ]] || { echo "--site=kod gerekli (a-z0-9-, 2–20)" >&2; exit 2; }
[[ "$PHP" =~ ^8\.[3-9]$ ]] || { echo "--php=8.3+ olmalı" >&2; exit 2; }
if [[ $SSL -eq 1 && -z "$EMAIL" ]]; then echo "--ssl için --email gerekli (Let's Encrypt)" >&2; exit 2; fi

SITE_PATH="/var/www/${SITE}"
DB_NAME="${SITE//-/_}"
CRED="/root/${SITE}-credentials"
REPO_DIR="$(cd "$(dirname "$0")/.." && pwd)"

run() { # komutu göster; --dry-run değilse çalıştır
  echo "+ $*"
  [[ $DRY -eq 1 ]] || bash -c "$*"
}
step() { echo; echo "== $*"; }

if [[ $DRY -eq 0 ]]; then
  [[ $EUID -eq 0 ]] || { echo "root ile çalıştırın (sudo)" >&2; exit 1; }
  grep -q 'Ubuntu 24' /etc/os-release || echo "Uyarı: Ubuntu 24.04 dışında denenmedi." >&2
fi

step "Paketler"
run "apt-get update -y"
run "DEBIAN_FRONTEND=noninteractive apt-get install -y nginx mysql-server redis-server supervisor certbot python3-certbot-nginx ufw git unzip curl acl"
run "DEBIAN_FRONTEND=noninteractive apt-get install -y php${PHP}-fpm php${PHP}-cli php${PHP}-mysql php${PHP}-intl php${PHP}-bcmath php${PHP}-gd php${PHP}-mbstring php${PHP}-xml php${PHP}-zip php${PHP}-curl php${PHP}-redis"

step "Composer (imza doğrulamalı resmî kurucu)"
if [[ $DRY -eq 1 ]] || ! command -v composer >/dev/null; then
  run "cd /tmp && EXPECTED=\$(curl -fsSL https://composer.github.io/installer.sig) && curl -fsSL https://getcomposer.org/installer -o composer-setup.php && ACTUAL=\$(php -r \"echo hash_file('sha384', 'composer-setup.php');\") && [ \"\$EXPECTED\" = \"\$ACTUAL\" ] && php composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer && rm composer-setup.php"
fi

step "Sistem kullanıcısı ve klasörler"
if [[ $DRY -eq 1 ]] || ! id "$USER_NAME" >/dev/null 2>&1; then
  run "useradd --create-home --shell /bin/bash ${USER_NAME}"
fi
run "usermod -aG www-data ${USER_NAME}"
run "install -d -o ${USER_NAME} -g www-data -m 2775 ${SITE_PATH} ${SITE_PATH}/releases ${SITE_PATH}/shared ${SITE_PATH}/shared/storage"

step "Node.js (nvm, kullanıcıya)"
run "sudo -u ${USER_NAME} bash -c 'test -d ~/.nvm || (curl -fsSL https://raw.githubusercontent.com/nvm-sh/nvm/v0.40.1/install.sh | bash)'"
run "sudo -u ${USER_NAME} bash -c '. ~/.nvm/nvm.sh && nvm install $(cat "${REPO_DIR}/.nvmrc" 2>/dev/null || echo 22)'"

step "MySQL: veritabanı ve yalnızca ona yetkili kullanıcı"
if [[ $DRY -eq 1 ]] || ! grep -q '^DB_PASSWORD=' "$CRED" 2>/dev/null; then
  DB_PASS="$(openssl rand -base64 36 | tr -dc 'A-Za-z0-9' | head -c 32)"
  run "mysql -e \"CREATE DATABASE IF NOT EXISTS \\\`${DB_NAME}\\\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS '${DB_NAME}'@'localhost' IDENTIFIED BY '***'; GRANT ALL ON \\\`${DB_NAME}\\\`.* TO '${DB_NAME}'@'localhost';\" # parola /root/…-credentials"
  if [[ $DRY -eq 0 ]]; then
    mysql -e "ALTER USER '${DB_NAME}'@'localhost' IDENTIFIED BY '${DB_PASS}'; FLUSH PRIVILEGES;"
    umask 077; printf 'DB_DATABASE=%s\nDB_USERNAME=%s\nDB_PASSWORD=%s\n' "$DB_NAME" "$DB_NAME" "$DB_PASS" > "$CRED"
  fi
fi

step "Redis: yalnızca yerel"
run "sed -i 's/^#\\?\\s*bind .*/bind 127.0.0.1 ::1/' /etc/redis/redis.conf && systemctl restart redis-server"

step "nginx sunucu bloğu"
NGINX_CONF="/etc/nginx/sites-available/${SITE}.conf"
run "sed -e 's#{DOMAIN}#${DOMAIN}#g' -e 's#{SITE_PATH}#${SITE_PATH}#g' -e 's#{PHP_FPM_SOCK}#/run/php/php${PHP}-fpm.sock#g' '${REPO_DIR}/deploy/nginx.conf.example' > '${NGINX_CONF}'"
run "ln -sf '${NGINX_CONF}' /etc/nginx/sites-enabled/${SITE}.conf && rm -f /etc/nginx/sites-enabled/default"
if [[ $SSL -eq 1 ]]; then
  run "certbot --nginx --non-interactive --agree-tos -m '${EMAIL}' -d '${DOMAIN}' -d 'www.${DOMAIN}' --redirect"
else
  echo "  (HTTPS sonra: certbot --nginx -d ${DOMAIN} -d www.${DOMAIN})"
fi
run "nginx -t && systemctl reload nginx"

step "PHP ayarları (OPcache, sınırlar)"
run "install -m 644 '${REPO_DIR}/deploy/php.ini.example' /etc/php/${PHP}/fpm/conf.d/99-store.ini && systemctl restart php${PHP}-fpm"

step "Horizon (supervisor) ve zamanlayıcı (cron)"
run "sed -e 's#{SITE}#${SITE}#g' -e 's#{SITE_PATH}#${SITE_PATH}#g' -e 's#{USER}#${USER_NAME}#g' '${REPO_DIR}/deploy/horizon.supervisor.conf.example' > /etc/supervisor/conf.d/horizon-${SITE}.conf"
run "sed -e 's#{SITE_PATH}#${SITE_PATH}#g' -e 's#{USER}#${USER_NAME}#g' '${REPO_DIR}/deploy/crontab.example' | grep -v '^#' > /etc/cron.d/store-${SITE} && chmod 644 /etc/cron.d/store-${SITE}"
run "supervisorctl reread && supervisorctl update"

step "Güvenlik duvarı"
run "ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw --force enable"

echo
echo "Hazır. Sonraki adımlar (docs/INSTALL.md):"
echo "  1) Kodu ${SITE_PATH}/releases/<sürüm> altına alın ve current bağlantısını kurun (deploy/deploy.sh)."
echo "  2) composer install --no-dev && npm ci && npm run build"
echo "  3) Veritabanı bilgileri: ${CRED} (yalnızca root okur)"
echo "  4) php artisan store:install-token → https://${DOMAIN}/kurulum  ya da  store:install --config=install.json"
