#!/usr/bin/env bash
# Yayın sonrası duman testi (docs/LAUNCH.md). Kullanım: deploy/smoke.sh https://www.ornek.com [yonetim-yolu]
# Yalnızca GET/HEAD yapar; veri yazmaz. Hata sayısı > 0 ise çıkış kodu 1.
set -uo pipefail

BASE="${1:?Kullanım: deploy/smoke.sh https://alan-adi [yonetim-yolu]}"
BASE="${BASE%/}"
ADMIN="${2:-}"
FAIL=0

status() { curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$1"; }

expect_status() { # url beklenen...
  local url="$1"; shift
  local got; got="$(status "$url")"
  for want in "$@"; do [[ "$got" == "$want" ]] && { printf '  ok   %s %s\n' "$got" "$url"; return; }; done
  printf '  HATA %s %s (beklenen: %s)\n' "$got" "$url" "$*"; FAIL=$((FAIL + 1))
}

echo "Sayfalar"
for path in / /up /robots.txt /sitemap.xml /sepet /giris /siparis-takip /yasal/kvkk-aydinlatma-metni /yasal/iptal-ve-iade-kosullari; do
  expect_status "$BASE$path" 200
done
[[ -n "$ADMIN" ]] && expect_status "$BASE/$ADMIN/login" 200 302 403   # IP kısıtlıysa 403 normal

echo "Gizli kalması gerekenler"
for path in /.env /.git/config /composer.json /storage/logs/laravel.log /vendor/autoload.php /phpinfo.php /sites/README.md /horizon /telescope; do
  expect_status "$BASE$path" 403 404 302
done

echo "HTTP → HTTPS"
if [[ "$BASE" == https://* ]]; then
  http_url="http://${BASE#https://}/"
  loc="$(curl -s -o /dev/null -w '%{redirect_url}' --max-time 15 "$http_url")"
  if [[ "$loc" == https://* ]]; then echo "  ok   $http_url → $loc"; else echo "  HATA $http_url HTTPS'e yönlenmiyor"; FAIL=$((FAIL + 1)); fi
fi

echo "Güvenlik başlıkları"
headers="$(curl -sI --max-time 15 "$BASE/" | tr -d '\r' | tr '[:upper:]' '[:lower:]')"
required=(content-security-policy x-content-type-options referrer-policy x-frame-options)
[[ "$BASE" == https://* ]] && required+=(strict-transport-security)
for h in "${required[@]}"; do
  if grep -q "^$h:" <<<"$headers"; then echo "  ok   $h"; else echo "  HATA $h yok"; FAIL=$((FAIL + 1)); fi
done
if grep -q '^x-powered-by:' <<<"$headers"; then echo "  HATA x-powered-by sızıyor (php.ini expose_php=Off)"; FAIL=$((FAIL + 1)); fi

echo "İçerik"
robots="$(curl -s --max-time 15 "$BASE/robots.txt")"
if grep -qi 'sitemap:' <<<"$robots"; then echo "  ok   robots.txt site haritasını gösteriyor"; else echo "  UYARI robots.txt site haritası içermiyor (dizinleme kapalı olabilir)"; fi

echo
if [[ $FAIL -gt 0 ]]; then echo "Duman testi: $FAIL hata"; exit 1; fi
echo "Duman testi temiz."
