#!/usr/bin/env bash
# Sıfır kesintili dağıtım (atomik sürüm klasörü + sembolik bağlantı). Her site için ayrı çalıştırılır.
#
#   SITE_PATH=/var/www/tesbih REPO=git@github.com:kurum/magaza.git deploy/deploy.sh            # dağıt
#   SITE_PATH=/var/www/tesbih deploy/deploy.sh rollback                                           # bir önceki sürüme dön
#
# Dizin düzeni: $SITE_PATH/{repo (git aynası), releases/<zaman>, shared/{.env,storage}, current -> releases/<son>}
# Web sunucusu kökü: $SITE_PATH/current/public. Ayrıntı: docs/DEPLOY.md
set -euo pipefail

SITE_PATH="${SITE_PATH:?SITE_PATH gerekli}"
BRANCH="${BRANCH:-main}"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
KEEP="${KEEP:-5}"                              # saklanacak sürüm sayısı
RELOAD_FPM="${RELOAD_FPM:-}"                   # örn. "sudo -S service php8.6-fpm reload" (OPcache validate_timestamps=0 ise gerekli)
ACTION="${1:-deploy}"

releases="$SITE_PATH/releases"
shared="$SITE_PATH/shared"
current="$SITE_PATH/current"

log() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }

switch_to() {
  ln -sfn "$1" "$current.tmp"
  mv -Tf "$current.tmp" "$current"            # atomik değişim (GNU mv)
  if [ -n "$RELOAD_FPM" ]; then eval "$RELOAD_FPM"; fi
}

if [ "$ACTION" = "rollback" ]; then
  previous="$(ls -1dt "$releases"/*/ | sed -n 2p)"
  [ -n "$previous" ] || { echo "Geri dönülecek önceki sürüm yok." >&2; exit 1; }
  log "Geri alınıyor: $previous"
  switch_to "${previous%/}"
  (cd "$current" && "$PHP" artisan optimize && "$PHP" artisan horizon:terminate) || true
  log "Not: geri alma veritabanı migration'larını geri ALMAZ (migration'lar geriye uyumlu yazılır — docs/DEPLOY.md)."
  exit 0
fi

REPO="${REPO:?REPO gerekli (ilk dağıtımda git adresi)}"
release="$releases/$(date +%Y%m%d%H%M%S)"
mkdir -p "$releases" "$shared/storage"
[ -f "$shared/.env" ] || { echo "$shared/.env yok: önce .env oluşturun (store:install veya panel)." >&2; exit 1; }

log "Kaynak alınıyor ($BRANCH)"
if [ ! -d "$SITE_PATH/repo" ]; then git clone --mirror "$REPO" "$SITE_PATH/repo"; fi
git --git-dir="$SITE_PATH/repo" remote update --prune
mkdir -p "$release"
git --git-dir="$SITE_PATH/repo" archive "$BRANCH" | tar -x -C "$release"

log "Paylaşılan dosyalar bağlanıyor"
ln -sfn "$shared/.env" "$release/.env"
rm -rf "$release/storage"
ln -sfn "$shared/storage" "$release/storage"
mkdir -p "$shared/storage/app/public" "$shared/storage/framework/"{cache/data,sessions,views} "$shared/storage/logs"

cd "$release"
log "Bağımlılıklar"
"$COMPOSER" install --no-dev --prefer-dist --no-interaction --optimize-autoloader --no-progress
if [ -f package-lock.json ]; then npm ci --no-audit --no-fund && npm run build && rm -rf node_modules; fi
ln -sfn "$shared/storage/app/public" "$release/public/storage"

log "Uygulama güncelleniyor (migration, önbellekler, kuyruk işçileri)"
"$PHP" artisan store:update

log "Yeni sürüme geçiliyor"
switch_to "$release"

log "Eski sürümler temizleniyor (son $KEEP kalır)"
ls -1dt "$releases"/*/ | tail -n +"$((KEEP + 1))" | xargs -r rm -rf

log "Tamam: $release"
